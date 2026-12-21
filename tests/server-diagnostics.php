<?php

namespace App\Models {
    class Server
    {
        public string $uuid = '11111111-2222-4333-8444-555555555555';
        public string $uuid_short = '11111111';
        public string $startup = '';
    }
}

namespace App\Repositories\Daemon {
    use App\Models\Server;

    enum State: string { case Running = 'running'; case Offline = 'offline'; }

    class DaemonServerRepository
    {
        public ?State $state = State::Running;
        public function setServer(Server $server): self { return $this; }
        public function getState(int $timeout): ?State { return $this->state; }
    }

    class DaemonFileRepository
    {
        public string $configuration = '';
        public array $entries = [];
        public function setServer(Server $server): self { return $this; }
        public function getContent(string $path, int $limit): string { return $this->configuration; }
        public function getDirectory(string $path): array { return $this->entries; }
    }
}

namespace Illuminate\Http\Client {
    class Response
    {
        public function __construct(private array $value) {}
        public function json(): array { return $this->value; }
    }
}

namespace KintareStudio\KintarePelican\Models {
    class KintareServerBinding
    {
        public ?string $kintare_server_id = null;
        public ?string $loki_version = null;
        public ?string $connector_mode = null;
        public ?int $connector_port = null;
        public ?\DateTimeInterface $loki_installed_at = null;
        public string $control_mode = 'REALM';
    }
}

namespace {
    use App\Models\Server;
    use App\Repositories\Daemon\DaemonFileRepository;
    use App\Repositories\Daemon\DaemonServerRepository;
    use App\Repositories\Daemon\State;
    use Illuminate\Http\Client\Response;
    use KintareStudio\KintarePelican\Models\KintareServerBinding;
    use KintareStudio\KintarePelican\Services\ConsoleBridgeService;
    use KintareStudio\KintarePelican\Services\LokiInstallerService;
    use KintareStudio\KintarePelican\Services\ServerDiagnosticsService;
    use KintareStudio\KintarePelican\Services\SignedWebhookService;

    require __DIR__ . '/../src/Services/ConsoleBridgeService.php';
    require __DIR__ . '/../src/Services/LokiInstallerService.php';
    require __DIR__ . '/../src/Services/SignedWebhookService.php';
    require __DIR__ . '/../src/Services/ServerDiagnosticsService.php';

    function now(): object
    {
        return new class {
            public function toIso8601String(): string { return '2026-12-20T12:00:00+00:00'; }
        };
    }

    function config(string $key, string $default): string
    {
        return $key === 'kintare-pelican.kintare_url' ? 'https://accounts.example.test/' : $default;
    }

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $server = new Server;
    $server->startup = 'java "-javaagent:./kintare-loki.jar=https://discovery.example.test/authlib-injector" -DLoki.auto_update=true -jar server.jar';
    $files = new DaemonFileRepository;
    $files->configuration = "enable-rcon=false\nmanagement-server-enabled=true\nmanagement-server-port=25585\nmanagement-server-secret=test-credential\n";
    $files->entries = [['name' => 'kintare-loki.jar', 'is_file' => true]];
    $daemon = new DaemonServerRepository;
    $console = new class extends ConsoleBridgeService {
        public array $lines = [];
        public int $reads = 0;
        public function recentLogs(Server $server, ?int $timeout = null): array { ++$this->reads; return $this->lines; }
        public function execute(Server $server, string $command, int $waitMs = 800): array { throw new LogicException('Diagnostics sent a console command'); }
    };
    $console->lines = [
        '[12:00:00] [Loki/INFO]: Hello Loki 2.7.8 World!',
        '[12:00:00] [Loki/INFO]: Using authlib-injector API Server: https://discovery.example.test/authlib-injector',
    ];
    $accounts = new class extends SignedWebhookService {
        public array $result = [];
        public array $payload = [];
        public function __construct() {}
        public function configured(): bool { return true; }
        public function send(string $event, array $payload = []): Response
        {
            check($event === 'server.diagnostics', 'Expected the diagnostics operation');
            $this->payload = $payload;
            return new Response($this->result);
        }
    };
    $accounts->result = ['linked' => true, 'profile' => ['id' => 'profile', 'name' => 'Survival', 'ownerPlayerName' => 'Builder'],
        'connector' => ['mode' => 'MANAGEMENT_SERVER', 'status' => 'verified', 'port' => 45555, 'version' => '3.1.0']];
    $installer = new class extends LokiInstallerService {
        public function __construct() {}
        public function resolveMetadataUrl(?string $override = null): string { return 'https://discovery.example.test:443/authlib-injector'; }
    };
    $service = new ServerDiagnosticsService($files, $daemon, $console, $accounts, $installer);

    $data = $service->inspect($server, null, true);
    check($accounts->payload === ['identifier' => $server->uuid_short, 'uuid' => $server->uuid, 'check_connector' => true], 'The physical server identity was not sent');
    check($data['link']['state'] === 'linked' && $data['link']['owner'] === 'Builder', 'Accounts binding should work without a local row');
    check($data['link']['accounts_url'] === 'https://accounts.example.test/servers?server=profile', 'The link does not target the confirmed profile');
    check($data['connectors']['management']['port'] === 25585 && $data['connectors']['management']['endpoint_port'] === 45555, 'Listener and external port were conflated');
    check($data['connectors']['management']['version'] === '3.1.0', 'MSMP discovery version is missing');
    check($data['loki']['state'] === 'loki_seen' && $data['loki']['observed_version'] === '2.7.8' && $data['loki']['auto_update'], 'Missing Loki startup evidence');
    check(!str_contains(json_encode($data), 'test-credential'), 'The view contains a server credential');

    $console->lines[] = '[12:00:01] [Loki/ERROR]: Failed to get server metadata';
    check($service->inspect($server, null, true)['loki']['state'] === 'startup_issue', 'Startup errors must be visible');
    check($service->inspect($server, null, false)['loki']['state'] === 'configured', 'Read-only permission must withhold log evidence');
    check($console->reads === 2, 'Console permissions did not prevent a log request');

    array_pop($console->lines);
    $server->startup = 'java -javaagent:./kintare-loki.jar=discovery.example.test -jar server.jar';
    $loki = $service->inspect($server, null, true)['loki'];
    check($loki['state'] === 'loki_seen' && $loki['provider'] === 'https://discovery.example.test', 'A bare provider must match its advertised metadata path');
    check($service->inspect($server, null, false)['loki']['state'] === 'configured', 'A bare provider should remain identifiable after its startup logs expire');
    $server->startup = 'java -javaagent:./kintare-loki.jar=other.example.test -jar server.jar';
    check($service->inspect($server, null, true)['loki']['state'] === 'provider_mismatch', 'A different provider must remain visible');

    $files->entries = [];
    check($service->inspect($server, null, true)['loki']['state'] === 'missing_file', 'A missing JAR was not detected');

    $binding = new KintareServerBinding;
    $binding->kintare_server_id = 'obsolete';
    $accounts->result = ['linked' => false];
    check($service->inspect($server, $binding, true)['link']['state'] === 'unbound', 'A stale local binding overrode Accounts');
    $accounts->result = ['received' => true];
    check($service->inspect($server, $binding, true)['link']['state'] === 'local_link', 'An older Accounts API was treated as authoritative');
    $daemon->state = State::Offline;
    $service->inspect($server, null, true);
    check($accounts->payload['check_connector'] === false, 'A stopped server should not receive connection probes');
    echo "Server diagnostics cases passed\n";
}
