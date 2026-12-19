<?php

namespace KintareStudio\KintarePelican\Http\Controllers;

use App\Models\Allocation;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Servers\BuildModificationService;
use App\Services\Servers\ServerCreationService;
use App\Services\Servers\ServerDeletionService;
use App\Services\Servers\StartupModificationService;
use App\Services\Servers\TransferServerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Http;
use KintareStudio\KintarePelican\Models\KintareServerBinding;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ServerController extends Controller
{
    public function __construct(
        private readonly DaemonServerRepository $daemonServerRepository,
        private readonly ServerCreationService $serverCreationService,
        private readonly ServerDeletionService $serverDeletionService,
        private readonly BuildModificationService $buildModificationService,
        private readonly StartupModificationService $startupModificationService,
        private readonly TransferServerService $transferServerService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $boundOnly = $request->boolean('bound_only', false);

        $query = Server::query()->with(['node', 'egg', 'allocation', 'allocations', 'kintareBinding']);
        if ($boundOnly) {
            $query->whereHas('kintareBinding');
        }

        $servers = $query->get()->map(fn (Server $server): array => $this->presentServer($server, false))->values()->all();

        return new JsonResponse([
            'servers' => $servers,
        ]);
    }

    public function show(string $serverKey): JsonResponse
    {
        $server = $this->resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse([
            'server' => $this->presentServer($server, true),
        ]);
    }

    public function destroy(Request $request, string $serverKey): JsonResponse
    {
        $server = $this->resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $force = $request->boolean('force', false);
        $this->serverDeletionService->withForce($force)->handle($server);

        return new JsonResponse(['deleted' => true, 'forced' => $force]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'egg_id' => ['required', 'integer', 'exists:eggs,id'],
            'docker_image' => ['required', 'string'],
            'startup' => ['required', 'string'],
            'environment' => ['sometimes', 'array'],
            'memory' => ['required', 'integer', 'min:128'],
            'swap' => ['sometimes', 'integer', 'min:-1'],
            'disk' => ['required', 'integer', 'min:256'],
            'io' => ['sometimes', 'integer', 'min:10', 'max:1000'],
            'cpu' => ['required', 'integer', 'min:0'],
            'allocation_id' => ['required', 'integer', 'exists:allocations,id'],
            'allocation_additional' => ['sometimes', 'array'],
            'allocation_additional.*' => ['integer', 'exists:allocations,id'],
            'external_id' => ['sometimes', 'nullable', 'string', 'max:191'],
            'kintare_server_id' => ['sometimes', 'nullable', 'string', 'max:128'],
            'control_mode' => ['sometimes', 'string', 'max:32'],
            'start_on_completion' => ['sometimes', 'boolean'],
            'skip_scripts' => ['sometimes', 'boolean'],
            'oom_killer' => ['sometimes', 'boolean'],
            'database_limit' => ['sometimes', 'integer', 'min:0'],
            'allocation_limit' => ['sometimes', 'integer', 'min:0'],
            'backup_limit' => ['sometimes', 'integer', 'min:0'],
        ]);

        $payload = [
            'name' => $validated['name'],
            'owner_id' => $validated['user_id'],
            'egg_id' => $validated['egg_id'],
            'image' => $validated['docker_image'],
            'startup' => $validated['startup'],
            'environment' => $validated['environment'] ?? [],
            'memory' => $validated['memory'],
            'swap' => $validated['swap'] ?? 0,
            'disk' => $validated['disk'],
            'io' => $validated['io'] ?? 500,
            'cpu' => $validated['cpu'],
            'allocation_id' => $validated['allocation_id'],
            'allocation_additional' => $validated['allocation_additional'] ?? [],
            'external_id' => $validated['external_id'] ?? $validated['kintare_server_id'] ?? null,
            'start_on_completion' => $validated['start_on_completion'] ?? false,
            'skip_scripts' => $validated['skip_scripts'] ?? false,
            'oom_killer' => $validated['oom_killer'] ?? false,
            'database_limit' => $validated['database_limit'] ?? 0,
            'allocation_limit' => $validated['allocation_limit'] ?? max(2, count($validated['allocation_additional'] ?? []) + 1),
            'backup_limit' => $validated['backup_limit'] ?? 5,
        ];

        $server = $this->serverCreationService->handle($payload, null, function (Server $created) use ($validated): void {
            if (!empty($validated['kintare_server_id'])) {
                KintareServerBinding::query()->updateOrCreate(
                    ['server_id' => $created->id],
                    [
                        'kintare_server_id' => $validated['kintare_server_id'],
                        'control_mode' => $validated['control_mode'] ?? 'REALM',
                    ]
                );
            }
        });

        $server->load(['node', 'egg', 'allocation', 'allocations', 'kintareBinding']);

        return new JsonResponse([
            'server' => $this->presentServer($server, false),
        ], Response::HTTP_CREATED);
    }

    public function bind(Request $request, string $serverKey): JsonResponse
    {
        $server = $this->resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'kintare_server_id' => ['required', 'string', 'max:128'],
            'control_mode' => ['sometimes', 'string', 'max:32'],
            'metadata' => ['sometimes', 'array'],
        ]);

        $binding = KintareServerBinding::query()->updateOrCreate(
            ['server_id' => $server->id],
            [
                'kintare_server_id' => $validated['kintare_server_id'],
                'control_mode' => $validated['control_mode'] ?? 'REALM',
                'metadata' => $validated['metadata'] ?? null,
            ]
        );

        return new JsonResponse([
            'binding' => $binding->toBridgePayload(),
            'server' => $this->presentServer($server->fresh(['node', 'egg', 'allocation', 'allocations', 'kintareBinding']), true),
        ]);
    }

    public function unbind(string $serverKey): JsonResponse
    {
        $server = $this->resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        KintareServerBinding::query()->where('server_id', $server->id)->delete();

        return new JsonResponse(['unbound' => true]);
    }

    public function power(Request $request, string $serverKey): JsonResponse
    {
        $server = $this->resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'signal' => ['required', 'string', 'in:start,stop,restart,kill'],
        ]);

        $this->daemonServerRepository->setServer($server)->power($validated['signal']);

        return new JsonResponse([
            'accepted' => true,
            'signal' => $validated['signal'],
        ], Response::HTTP_ACCEPTED);
    }

    public function command(Request $request, string $serverKey): JsonResponse
    {
        $server = $this->resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'command' => ['required', 'string', 'max:2048'],
        ]);

        Http::daemon($server->node)
            ->post("/api/servers/{$server->uuid}/commands", [
                'commands' => [$validated['command']],
            ])
            ->throw();

        return new JsonResponse([
            'accepted' => true,
        ], Response::HTTP_ACCEPTED);
    }

    public function updateBuild(Request $request, string $serverKey): JsonResponse
    {
        $server = $this->resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'memory' => ['sometimes', 'integer', 'min:128'],
            'swap' => ['sometimes', 'integer', 'min:-1'],
            'disk' => ['sometimes', 'integer', 'min:256'],
            'io' => ['sometimes', 'integer', 'min:10', 'max:1000'],
            'cpu' => ['sometimes', 'integer', 'min:0'],
            'allocation_id' => ['sometimes', 'integer', 'exists:allocations,id'],
            'add_allocations' => ['sometimes', 'array'],
            'add_allocations.*' => ['integer', 'exists:allocations,id'],
            'remove_allocations' => ['sometimes', 'array'],
            'remove_allocations.*' => ['integer', 'exists:allocations,id'],
        ]);

        $updated = $this->buildModificationService->handle($server, array_merge([
            'allocation_id' => $server->allocation_id,
            'memory' => $server->memory,
            'swap' => $server->swap,
            'io' => $server->io,
            'cpu' => $server->cpu,
            'disk' => $server->disk,
            'database_limit' => $server->database_limit,
            'allocation_limit' => $server->allocation_limit,
            'backup_limit' => $server->backup_limit,
        ], $validated));

        $updated->load(['node', 'egg', 'allocation', 'allocations', 'kintareBinding']);

        return new JsonResponse([
            'server' => $this->presentServer($updated, false),
        ]);
    }

    public function updateStartup(Request $request, string $serverKey): JsonResponse
    {
        $server = $this->resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'startup' => ['sometimes', 'string'],
            'image' => ['sometimes', 'string'],
            'docker_image' => ['sometimes', 'string'],
            'egg_id' => ['sometimes', 'integer', 'exists:eggs,id'],
            'environment' => ['sometimes', 'array'],
            'skip_scripts' => ['sometimes', 'boolean'],
        ]);

        // Pelican reads `docker_image`; accept the legacy `image` key as an alias.
        if (isset($validated['image']) && !isset($validated['docker_image'])) {
            $validated['docker_image'] = $validated['image'];
        }
        unset($validated['image']);

        // Without an ADMIN level Pelican drops startup / image / egg changes without any error.
        $previousLevel = $this->startupModificationService->getUserLevel();
        try {
            $updated = $this->startupModificationService
                ->setUserLevel(User::USER_LEVEL_ADMIN)
                ->handle($server, array_merge([
                    'startup' => $server->startup,
                    'docker_image' => $server->image,
                    'egg_id' => $server->egg_id,
                    'environment' => [],
                ], $validated));
        } finally {
            $this->startupModificationService->setUserLevel($previousLevel);
        }

        $updated->load(['node', 'egg', 'allocation', 'allocations', 'kintareBinding']);

        return new JsonResponse([
            'server' => $this->presentServer($updated, false),
        ]);
    }

    public function transfer(Request $request, string $serverKey): JsonResponse
    {
        $server = $this->resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'node_id' => ['required', 'integer', 'exists:nodes,id'],
            'allocation_id' => ['required', 'integer', 'exists:allocations,id'],
            'allocation_additional' => ['sometimes', 'array'],
            'allocation_additional.*' => ['integer', 'exists:allocations,id'],
        ]);

        $this->transferServerService->handle(
            $server,
            (int) $validated['node_id'],
            (int) $validated['allocation_id'],
            $validated['allocation_additional'] ?? []
        );

        return new JsonResponse([
            'accepted' => true,
            'node_id' => (int) $validated['node_id'],
            'allocation_id' => (int) $validated['allocation_id'],
        ], Response::HTTP_ACCEPTED);
    }

    public function cancelTransfer(string $serverKey): JsonResponse
    {
        $server = $this->resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $this->daemonServerRepository->setServer($server)->cancelTransfer();

        return new JsonResponse(['cancelled' => true]);
    }

    public static function resolveServer(string $serverKey): ?Server
    {
        $query = Server::query()->with(['node', 'egg', 'allocation', 'allocations', 'kintareBinding']);

        if (ctype_digit($serverKey)) {
            $byId = (clone $query)->where('id', (int) $serverKey)->first();
            if ($byId) {
                return $byId;
            }
        }

        return $query
            ->where('uuid_short', $serverKey)
            ->orWhere('uuid', $serverKey)
            ->orWhere('external_id', $serverKey)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentServer(Server $server, bool $includeLiveState): array
    {
        $live = null;
        if ($includeLiveState) {
            try {
                $live = $this->daemonServerRepository->setServer($server)->getDetailsIfAnswered(3);
            } catch (Throwable) {
                $live = null;
            }
        }

        /** @var KintareServerBinding|null $binding */
        $binding = $server->kintareBinding;

        return [
            'id' => $server->id,
            'identifier' => $server->uuid_short,
            'uuid' => $server->uuid,
            'external_id' => $server->external_id,
            'name' => $server->name,
            'status' => $server->status,
            'node_id' => $server->node_id,
            'egg_id' => $server->egg_id,
            'image' => $server->image,
            'startup' => $server->startup,
            'limits' => [
                'memory' => $server->memory,
                'swap' => $server->swap,
                'disk' => $server->disk,
                'io' => $server->io,
                'cpu' => $server->cpu,
            ],
            'primary_allocation' => $server->allocation ? [
                'id' => $server->allocation->id,
                'ip' => $server->allocation->ip,
                'alias' => $server->allocation->alias,
                'port' => $server->allocation->port,
            ] : null,
            'allocations' => $server->allocations->map(fn (Allocation $allocation): array => [
                'id' => $allocation->id,
                'ip' => $allocation->ip,
                'alias' => $allocation->alias,
                'port' => $allocation->port,
                'is_primary' => $allocation->id === $server->allocation_id,
            ])->values()->all(),
            'transferring' => $server->transfer !== null,
            'live' => $live,
            'binding' => $binding?->toBridgePayload(),
        ];
    }
}
