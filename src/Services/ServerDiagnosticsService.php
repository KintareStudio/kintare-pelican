<?php

namespace KintareStudio\KintarePelican\Services;

use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use KintareStudio\KintarePelican\Models\KintareServerBinding;
use Throwable;

class ServerDiagnosticsService
{
    public function __construct(
        private readonly DaemonFileRepository $files,
        private readonly DaemonServerRepository $daemon,
        private readonly ConsoleBridgeService $console,
        private readonly SignedWebhookService $accounts,
        private readonly LokiInstallerService $installer,
    ) {}

    public function inspect(Server $server, ?KintareServerBinding $binding, bool $readConsole): array
    {
        $power = $this->power($server);
        $remote = $this->accountsStatus($server, $power === 'running');
        $configuration = $this->configuration($server, $power);
        $endpoint = $remote['connector'] ?? null;
        $localMode = strtoupper((string) $binding?->connector_mode);
        $connectors = [];
        foreach (['rcon' => ['enable-rcon', 'rcon.port', 25575],
            'management' => ['management-server-enabled', 'management-server-port', 0]] as $mode => [$flag, $port, $default]) {
            $selected = ($endpoint['mode'] ?? null) === ($mode === 'rcon' ? 'RCON' : 'MANAGEMENT_SERVER');
            $connectors[$mode] = [
                'enabled' => $configuration === null ? null : $this->enabled($configuration[$flag] ?? ''),
                'port' => $this->port($configuration === null ? null : ($configuration[$port] ?? $default)),
                'endpoint_port' => $selected ? $this->port($endpoint['port'] ?? null) : null,
                'saved_port' => $configuration === null && in_array($localMode, $mode === 'rcon' ? ['RCON'] : ['MANAGEMENT', 'MANAGEMENT_SERVER'], true)
                    ? $this->port($binding?->connector_port) : null,
                'selected' => $selected,
                'status' => $selected ? ($endpoint['status'] ?? 'unchecked') : 'unchecked',
                'checked_at' => $selected ? ($endpoint['checked_at'] ?? null) : null,
                'version' => $selected ? ($endpoint['version'] ?? null) : null,
            ];
        }
        $connectors['management']['tls'] = isset($configuration['management-server-tls-enabled'])
            ? $this->enabled($configuration['management-server-tls-enabled']) : null;

        return [
            'checked_at' => now()->toIso8601String(),
            'power' => $power,
            'link' => $this->link($remote, $binding),
            'connectors' => $connectors,
            'loki' => $this->loki($server, $binding, $power, $readConsole),
        ];
    }

    private function power(Server $server): string
    {
        try {
            return $this->daemon->setServer($server)->getState(2)?->value ?? 'unknown';
        } catch (Throwable) {
            return 'unknown';
        }
    }

    private function accountsStatus(Server $server, bool $checkConnector): array
    {
        if (!$this->accounts->configured()) {
            return ['state' => 'unpaired'];
        }
        try {
            $answer = $this->accounts->send('server.diagnostics', [
                'identifier' => $server->uuid_short,
                'uuid' => $server->uuid,
                'check_connector' => $checkConnector,
            ])->json();
            if (($answer['linked'] ?? null) === false) {
                return ['state' => 'unbound'];
            }
            if (($answer['linked'] ?? null) === true && is_array($answer['profile'] ?? null)) {
                return ['state' => 'linked', 'profile' => $answer['profile'], 'connector' => $answer['connector'] ?? null];
            }
        } catch (Throwable) {
            // The configuration on disk and evidence from Wings are still useful.
        }

        return ['state' => 'accounts_unknown'];
    }

    private function link(array $remote, ?KintareServerBinding $binding): array
    {
        $account = $remote['profile'] ?? [];
        $local = $binding?->kintare_server_id;
        $state = $remote['state'];
        if ($local && in_array($state, ['accounts_unknown', 'unpaired'], true)) {
            $state = 'local_link';
        }
        $base = $this->safeUrl((string) config('kintare-pelican.kintare_url', ''));
        $url = $base ? "{$base}/servers" : null;
        if ($url && $state === 'linked' && isset($account['id'])) {
            $url .= '?server=' . rawurlencode((string) $account['id']);
        }

        return [
            'state' => $state,
            'id' => $account['id'] ?? ($state === 'local_link' ? $local : null),
            'name' => $account['name'] ?? null,
            'owner' => $account['ownerPlayerName'] ?? null,
            'active' => $account['active'] ?? null,
            'realm_id' => $account['realmId'] ?? null,
            'control_mode' => $account['controlMode'] ?? ($state === 'local_link' ? $binding?->control_mode : null),
            'runtime_mode' => $account['runtimeMode'] ?? null,
            'runtime_status' => $account['runtimeStatus'] ?? null,
            'minecraft' => $account['minecraftVersion'] ?? null,
            'accounts_url' => $url,
        ];
    }

    private function configuration(Server $server, string $power): ?array
    {
        if ($power === 'unknown' || $power === 'missing') {
            return null;
        }
        try {
            $raw = $this->files->setServer($server)->getContent('server.properties', 512 * 1024);
        } catch (FileNotFoundException) {
            return [];
        } catch (Throwable) {
            return null;
        }
        // Only read non-secret scalar fields. Preserve the last definition of each property.
        $result = [];
        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            if (preg_match('/^\h*(enable-rcon|rcon\.port|management-server-enabled|management-server-port|management-server-tls-enabled)\h*(?:[=:]\h*|\h+)(.*)$/D', $line, $matches)) {
                $result[$matches[1]] = trim($matches[2]);
            }
        }

        return $result;
    }

    private function loki(Server $server, ?KintareServerBinding $binding, string $power, bool $readConsole): array
    {
        // Inspect the Java arguments without running or rendering the startup command.
        $options = $this->lokiOptions($server->startup);
        $agents = $options['agents'];
        $jar = $agents[0]['jar'] ?? null;
        $provider = $agents[0]['provider'] ?? $options['legacy_provider'];
        $expected = null;
        try {
            $expected = $this->safeUrl($this->installer->resolveMetadataUrl());
        } catch (Throwable) {
            // A manually installed agent may use a provider even on an unpaired panel.
        }
        if ($provider !== null) {
            $provider = trim($provider);
            $provider = $this->safeUrl(str_contains($provider, '://') ? $provider : 'https://' . $provider);
        }
        $file = $jar ? $this->jarExists($server, $jar, $power) : null;
        $evidence = $readConsole && $power === 'running' && $jar ? $this->lokiEvidence($server) : [];
        $runtimeProvider = $evidence['provider'] ?? null;
        $state = match (true) {
            count($agents) > 1 => 'multiple_agents',
            $jar === null => 'not_configured',
            $file === false => 'missing_file',
            $provider === null => 'provider_unknown',
            $expected !== null && !$this->matchesProvider($provider, $expected) => 'provider_mismatch',
            $runtimeProvider !== null && !$this->matchesProvider($provider, $runtimeProvider) => 'running_other_provider',
            ($evidence['error'] ?? false) => 'startup_issue',
            $power === 'offline' => 'offline',
            isset($evidence['version'], $evidence['provider']) => 'loki_seen',
            default => 'configured',
        };

        return [
            'state' => $state,
            'jar' => $jar === null ? null : basename($jar),
            'file_present' => $file,
            'provider' => $provider,
            'expected_provider' => $expected,
            'running_provider' => $runtimeProvider,
            'installed_version' => $binding?->loki_version,
            'observed_version' => $evidence['version'] ?? null,
            'installed_at' => $binding?->loki_installed_at?->toIso8601String(),
            'auto_update' => $jar !== null && $options['auto_update'],
            'update_failed' => $evidence['update_failed'] ?? false,
        ];
    }

    private function matchesProvider(string $configured, string $resolved): bool
    {
        return $configured === $resolved
            || (parse_url($configured, PHP_URL_PATH) === null && str_starts_with($resolved, $configured . '/'));
    }

    private function lokiOptions(string $startup): array
    {
        preg_match_all(<<<'REGEX'
        /(?:[^\s"']++|"[^"]*"|'[^']*')+/
        REGEX, $startup, $tokens);
        $options = ['agents' => [], 'legacy_provider' => null, 'auto_update' => false];
        foreach ($tokens[0] as $token) {
            $token = str_replace(['"', "'"], '', $token);
            if (in_array($token, ['-jar', '-m', '--module'], true)) {
                break;
            }
            if (str_starts_with($token, '-javaagent:')) {
                [$jar, $provider] = array_pad(explode('=', substr($token, strlen('-javaagent:')), 2), 2, null);
                if (str_contains(strtolower(basename($jar)), 'loki')) {
                    $options['agents'][] = ['jar' => $jar, 'provider' => $provider];
                }
            } elseif (str_starts_with($token, '-DLoki.url=')) {
                $options['legacy_provider'] = substr($token, strlen('-DLoki.url='));
            } elseif (str_starts_with($token, '-DLoki.auto_update=')) {
                $options['auto_update'] = strtolower(substr($token, strlen('-DLoki.auto_update='))) === 'true';
            }
        }

        return $options;
    }

    private function jarExists(Server $server, string $path, string $power): ?bool
    {
        $path = preg_replace('~^(?:/home/container/|\./)~', '', $path);
        if (in_array($power, ['unknown', 'missing'], true)
            || !is_string($path) || !preg_match('~^(?:[A-Za-z0-9_.-]+/)*[A-Za-z0-9_.-]+\.jar$~iD', $path)
            || in_array('..', explode('/', $path), true)
        ) {
            return null;
        }
        try {
            $directory = dirname($path);
            $entries = $this->files->setServer($server)->getDirectory($directory === '.' ? '/' : '/' . $directory);
            if (!array_is_list($entries)) {
                return null;
            }
            foreach ($entries as $entry) {
                if (($entry['name'] ?? null) === basename($path) && ($entry['is_file'] ?? true) === true) {
                    return true;
                }
            }

            return false;
        } catch (Throwable) {
            return null;
        }
    }

    private function lokiEvidence(Server $server): array
    {
        try {
            $evidence = [];
            foreach ($this->console->recentLogs($server, 3) as $line) {
                if (!preg_match('/^\s*\[[^\]]+\]\s+\[Loki\/(INFO|WARN|ERROR)\]:\s*(.*)$/', $line, $matches)) {
                    continue;
                }
                $message = $matches[2];
                if (preg_match('/^Hello Loki ([A-Za-z0-9.+-]{1,40}) World!$/D', $message, $match)) {
                    $evidence = ['version' => $match[1], 'update_failed' => $evidence['update_failed'] ?? false];
                } elseif (str_starts_with($message, 'Using authlib-injector API Server: ')) {
                    $evidence['provider'] = $this->safeUrl(substr($message, strlen('Using authlib-injector API Server: ')));
                } elseif ($matches[1] === 'ERROR' && str_starts_with($message, 'Auto-update failed')) {
                    $evidence['update_failed'] = true;
                } elseif (($matches[1] === 'ERROR' && preg_match('/TLS FAILED|FAILED TO CONNECT|Connection failed|Failed to get server metadata|forbidden/i', $message))
                    || str_contains($message, 'Launching in offline mode')) {
                    $evidence['error'] = true;
                }
            }

            return $evidence;
        } catch (Throwable) {
            return [];
        }
    }

    private function safeUrl(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || !isset($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
        ) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? null;
        if ($port === ($scheme === 'https' ? 443 : 80)) {
            $port = null;
        }

        return $scheme . '://' . strtolower($parts['host'])
            . ($port === null ? '' : ":{$port}") . rtrim($parts['path'] ?? '', '/');
    }

    private function enabled(string $value): bool
    {
        return strtolower($value) === 'true';
    }

    private function port(mixed $value): ?int
    {
        $port = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 65535]]);

        return $port === false ? null : $port;
    }
}
