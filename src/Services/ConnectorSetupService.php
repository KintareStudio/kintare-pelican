<?php

namespace KintareStudio\KintarePelican\Services;

use App\Models\Allocation;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Services\Servers\BuildModificationService;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Str;
use KintareStudio\KintarePelican\Models\KintareServerBinding;
use RuntimeException;

class ConnectorSetupService
{
    public function __construct(
        private readonly DaemonFileRepository $daemonFileRepository,
        private readonly BuildModificationService $buildModificationService,
    ) {}

    /**
     * Configure RCON or Management Server in server.properties using a dedicated server allocation.
     *
     * @return array<string, mixed>
     */
    public function configure(Server $server, ?string $mode = null, ?int $preferredPort = null): array
    {
        $resolvedMode = strtolower($mode ?? (string) config('kintare-pelican.auto_configure_connector', 'rcon'));
        if (!in_array($resolvedMode, ['rcon', 'management'], true)) {
            throw new RuntimeException("Unsupported connector mode '{$resolvedMode}'. Use 'rcon' or 'management'.");
        }

        $allocation = $this->ensureConnectorAllocation($server, $preferredPort);
        $secret = Str::random(32);

        $existingContent = '';
        try {
            $existingContent = $this->daemonFileRepository
                ->setServer($server)
                ->getContent('server.properties', 512 * 1024);
        } catch (FileNotFoundException) {
            $existingContent = "# Managed by Kintare Bridge\n";
        }

        $updates = $resolvedMode === 'management'
            ? [
                'management-server-enabled' => 'true',
                'management-server-host' => '0.0.0.0',
                'management-server-port' => (string) $allocation->port,
                'management-server-secret' => $secret,
                'management-server-tls-enabled' => 'false',
            ]
            : [
                'enable-rcon' => 'true',
                'rcon.port' => (string) $allocation->port,
                'rcon.password' => $secret,
            ];

        $updatedContent = $this->applyProperties($existingContent, $updates);

        $this->daemonFileRepository
            ->setServer($server)
            ->putContent('server.properties', $updatedContent);

        $binding = KintareServerBinding::query()->updateOrCreate(
            ['server_id' => $server->id],
            [
                'connector_mode' => strtoupper($resolvedMode),
                'connector_port' => $allocation->port,
            ]
        );

        $host = $allocation->alias ?: $allocation->ip;
        if ($host === '0.0.0.0' && $server->node) {
            $host = $server->node->fqdn;
        }

        return [
            'configured' => true,
            'mode' => strtoupper($resolvedMode),
            'host' => $host,
            'port' => $allocation->port,
            'secret' => $secret,
            'allocation_id' => $allocation->id,
            'binding' => $binding->toBridgePayload(),
        ];
    }

    private function ensureConnectorAllocation(Server $server, ?int $preferredPort): Allocation
    {
        $server->loadMissing('allocations');

        $secondary = $server->allocations
            ->filter(fn (Allocation $allocation): bool => $allocation->id !== $server->allocation_id);

        if ($preferredPort !== null) {
            $matching = $secondary->firstWhere('port', $preferredPort);
            if ($matching instanceof Allocation) {
                return $matching;
            }
        }

        if ($secondary->isNotEmpty()) {
            /** @var Allocation $first */
            $first = $secondary->first();

            return $first;
        }

        $freeQuery = Allocation::query()
            ->where('node_id', $server->node_id)
            ->whereNull('server_id');

        if ($preferredPort !== null) {
            $freeQuery->where('port', $preferredPort);
        }

        $candidate = $freeQuery->orderBy('port')->first();
        if (!$candidate) {
            throw new RuntimeException('No secondary allocation available on this node for the Minecraft connector.');
        }

        $this->buildModificationService->handle($server, [
            'allocation_id' => $server->allocation_id,
            'memory' => $server->memory,
            'swap' => $server->swap,
            'io' => $server->io,
            'cpu' => $server->cpu,
            'disk' => $server->disk,
            'database_limit' => $server->database_limit,
            'allocation_limit' => max((int) $server->allocation_limit, $server->allocations->count() + 1),
            'backup_limit' => $server->backup_limit,
            'add_allocations' => [$candidate->id],
        ]);

        return $candidate->fresh() ?? $candidate;
    }

    /**
     * @param  array<string, string>  $updates
     */
    public function applyProperties(string $content, array $updates): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $content) ?: [];
        $remaining = $updates;
        $output = [];

        foreach ($lines as $line) {
            $trimmed = ltrim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '!')) {
                $output[] = $line;
                continue;
            }

            $parts = preg_split('/\s*[=:]\s*/', $trimmed, 2);
            $key = $parts[0] ?? '';

            if ($key !== '' && array_key_exists($key, $remaining)) {
                $output[] = "{$key}={$remaining[$key]}";
                unset($remaining[$key]);
            } else {
                $output[] = $line;
            }
        }

        foreach ($remaining as $key => $value) {
            $output[] = "{$key}={$value}";
        }

        return implode("\n", $output) . "\n";
    }
}
