<?php

namespace KintareStudio\KintarePelican\Services;

use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Servers\StartupModificationService;
use Illuminate\Support\Facades\Http;
use KintareStudio\KintarePelican\Models\KintareServerBinding;
use RuntimeException;

class LokiInstallerService
{
    public const JAR_FILENAME = 'kintare-loki.jar';

    public function __construct(
        private readonly DaemonFileRepository $daemonFileRepository,
        private readonly DaemonServerRepository $daemonServerRepository,
        private readonly StartupModificationService $startupModificationService,
    ) {}

    /**
     * Download the latest Loki release, verify SHA-256, upload to Wings, and patch startup flags.
     *
     * @return array<string, mixed>
     */
    public function install(Server $server, ?string $metadataUrl = null, bool $restartIfRunning = true): array
    {
        $resolvedMetadataUrl = $this->resolveMetadataUrl($metadataUrl);
        $repository = trim((string) config('kintare-pelican.loki_repository', 'KintareStudio/Loki'));
        $autoUpdate = (bool) config('kintare-pelican.loki_auto_update', true);

        $release = $this->fetchLatestRelease($repository);
        $jarBytes = Http::timeout(60)
            ->withHeaders(['User-Agent' => 'kintare-pelican/1.0'])
            ->get($release['download_url'])
            ->throw()
            ->body();

        $actualSha256 = hash('sha256', $jarBytes);
        if ($release['expected_sha256'] !== null && !hash_equals($release['expected_sha256'], $actualSha256)) {
            throw new RuntimeException(sprintf(
                'Loki SHA-256 mismatch: expected %s, got %s.',
                $release['expected_sha256'],
                $actualSha256
            ));
        }

        $this->daemonFileRepository
            ->setServer($server)
            ->putContent(self::JAR_FILENAME, $jarBytes);

        $patchedStartup = $this->patchStartupCommand(
            (string) $server->startup,
            $resolvedMetadataUrl,
            $repository,
            $autoUpdate
        );

        if ($patchedStartup !== $server->startup) {
            // StartupModificationService only persists `startup` / `docker_image` when its user
            // level is ADMIN, and the default is USER. Bridge requests have no authenticated
            // panel user, so without this the call succeeds while silently changing nothing.
            $previousLevel = $this->startupModificationService->getUserLevel();
            try {
                $this->startupModificationService
                    ->setUserLevel(User::USER_LEVEL_ADMIN)
                    ->handle($server, [
                        'startup' => $patchedStartup,
                        'docker_image' => $server->image,
                        'egg_id' => $server->egg_id,
                        'environment' => [],
                    ]);
            } finally {
                $this->startupModificationService->setUserLevel($previousLevel);
            }
            $server->refresh();
        }

        if (!str_contains((string) $server->startup, self::JAR_FILENAME)) {
            throw new RuntimeException('Loki was uploaded but the startup command was not updated; the java agent is not active.');
        }

        $binding = KintareServerBinding::query()->updateOrCreate(
            ['server_id' => $server->id],
            [
                'loki_version' => $release['tag'],
                'loki_sha256' => $actualSha256,
                'loki_installed_at' => now(),
            ]
        );

        $restarted = false;
        if ($restartIfRunning) {
            $state = $this->daemonServerRepository->setServer($server)->getState(3);
            if ($state !== null && $state->value === 'running') {
                $this->daemonServerRepository->setServer($server)->power('restart');
                $restarted = true;
            }
        }

        return [
            'installed' => true,
            'version' => $release['tag'],
            'sha256' => $actualSha256,
            'metadata_url' => $resolvedMetadataUrl,
            'startup' => $patchedStartup,
            'restarted' => $restarted,
            'binding' => $binding->toBridgePayload(),
        ];
    }

    public function resolveMetadataUrl(?string $override = null): string
    {
        if (is_string($override) && trim($override) !== '') {
            return rtrim(trim($override), '/');
        }

        $base = trim((string) config('kintare-pelican.discovery_url', ''));
        if ($base === '') {
            $base = trim((string) config('kintare-pelican.kintare_url', ''));
        }
        if ($base === '') {
            throw new RuntimeException('Neither discovery_url nor kintare_url is configured in Kintare Bridge settings.');
        }

        $base = rtrim($base, '/');

        return str_ends_with($base, '/authlib-injector') ? $base : "{$base}/authlib-injector";
    }

    public function patchStartupCommand(
        string $startup,
        string $metadataUrl,
        string $repository,
        bool $autoUpdate
    ): string {
        $cleaned = preg_replace(
            '/\s*-javaagent:[^\s]*loki[^\s]*/i',
            '',
            $startup
        ) ?? $startup;

        $cleaned = preg_replace(
            '/\s*-DLoki\.(?:url|auto_update|update_repository|filteringV1\.authority)=[^\s]+/',
            '',
            $cleaned
        ) ?? $cleaned;

        $cleaned = trim(preg_replace('/\s{2,}/', ' ', $cleaned) ?? $cleaned);

        $flags = [
            '-javaagent:' . self::JAR_FILENAME . '=' . $metadataUrl,
        ];
        if ($autoUpdate) {
            $flags[] = '-DLoki.auto_update=true';
            $flags[] = '-DLoki.update_repository=' . $repository;
        }
        $injection = implode(' ', $flags);

        if (preg_match('/\s(-jar|-cp|-classpath|--class-path|-m|--module|@libraries\/|\$\()/', $cleaned, $matches, PREG_OFFSET_CAPTURE)) {
            $offset = (int) $matches[0][1];

            return substr($cleaned, 0, $offset) . ' ' . $injection . substr($cleaned, $offset);
        }

        if (preg_match('/^(?:[A-Za-z0-9_.\/-]*\/)?java(?:\.exe)?\b/', $cleaned, $matches)) {
            $len = strlen($matches[0]);

            return substr($cleaned, 0, $len) . ' ' . $injection . substr($cleaned, $len);
        }

        throw new RuntimeException('Startup command does not invoke Java directly; configure Loki manually.');
    }

    /**
     * @return array{tag: string, download_url: string, expected_sha256: string|null}
     */
    private function fetchLatestRelease(string $repository): array
    {
        $response = Http::timeout(20)
            ->withHeaders([
                'User-Agent' => 'kintare-pelican/1.0',
                'Accept' => 'application/vnd.github+json',
            ])
            ->get("https://api.github.com/repos/{$repository}/releases/latest")
            ->throw()
            ->json();

        $tag = (string) ($response['tag_name'] ?? 'latest');
        $assets = is_array($response['assets'] ?? null) ? $response['assets'] : [];

        $jarAsset = null;
        $shaAsset = null;
        foreach ($assets as $asset) {
            $name = strtolower((string) ($asset['name'] ?? ''));
            if (str_ends_with($name, '.jar') && !str_contains($name, 'sources') && !str_contains($name, 'javadoc')) {
                $jarAsset = $asset;
            } elseif (str_ends_with($name, '.sha256') || str_ends_with($name, '.sha256.txt')) {
                $shaAsset = $asset;
            }
        }

        if (!$jarAsset || empty($jarAsset['browser_download_url'])) {
            throw new RuntimeException("No downloadable .jar asset found in latest release of {$repository}.");
        }

        $expectedSha256 = null;
        if (!empty($jarAsset['digest']) && is_string($jarAsset['digest']) && str_starts_with($jarAsset['digest'], 'sha256:')) {
            $expectedSha256 = strtolower(substr($jarAsset['digest'], 7));
        } elseif ($shaAsset && !empty($shaAsset['browser_download_url'])) {
            $raw = trim(Http::timeout(15)->withHeaders(['User-Agent' => 'kintare-pelican/1.0'])->get($shaAsset['browser_download_url'])->body());
            if (preg_match('/\b([a-f0-9]{64})\b/i', $raw, $match)) {
                $expectedSha256 = strtolower($match[1]);
            }
        }

        return [
            'tag' => $tag,
            'download_url' => (string) $jarAsset['browser_download_url'],
            'expected_sha256' => $expectedSha256,
        ];
    }
}
