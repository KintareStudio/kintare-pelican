<?php

namespace App\Models {
    class Server { public int $id = 1; }
}

namespace Illuminate\Contracts\Filesystem {
    class FileNotFoundException extends \RuntimeException {}
}

namespace Illuminate\Support\Facades {
    class Cache
    {
        public static function lock(string $key, int $ttl): self { return new self; }
        public function block(int $seconds, callable $operation): mixed { return $operation(); }
    }
}

namespace App\Repositories\Daemon {
    use App\Models\Server;
    use Illuminate\Contracts\Filesystem\FileNotFoundException;

    class DaemonFileRepository
    {
        public array $files = [];
        public array $writes = [];

        public function setServer(Server $server): self { return $this; }
        public function getContent(string $file, int $limit): string
        {
            return $this->files[$file] ?? throw new FileNotFoundException($file);
        }
        public function putContent(string $file, string $content): void
        {
            $this->files[$file] = $content;
            $this->writes[] = $file;
        }
    }
}

namespace App\Services\Servers {
    class BuildModificationService {}
}

namespace {
    use App\Models\Server;
    use App\Repositories\Daemon\DaemonFileRepository;
    use App\Services\Servers\BuildModificationService;
    use KintareStudio\KintarePelican\Services\ConnectorSetupService;
    use KintareStudio\KintarePelican\Services\ConsoleBridgeService;
    use KintareStudio\KintarePelican\Services\WhitelistService;

    require __DIR__ . '/../src/Services/ConsoleBridgeService.php';
    require __DIR__ . '/../src/Services/ConnectorSetupService.php';
    require __DIR__ . '/../src/Services/WhitelistService.php';

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $files = new DaemonFileRepository;
    $files->files['server.properties'] = "motd=Test world\nmax-players=20\nmax-players=25\n";
    $console = new class extends ConsoleBridgeService {
        public bool $running = false;
        public bool $fail = false;
        public array $commands = [];
        public function isRunning(Server $server): bool { return $this->running; }
        public function execute(Server $server, string $command, int $waitMs = 800): array
        {
            $this->commands[] = $command;
            if ($this->fail) {
                throw new RuntimeException('simulated Wings failure');
            }
            return ['output' => 'Reloaded the whitelist', 'lines' => ['Reloaded the whitelist']];
        }
    };
    $whitelist = new WhitelistService($files, $console, new ConnectorSetupService($files, new BuildModificationService));
    $server = new Server;
    $uuid = static fn (int $i): string => str_pad(dechex($i), 32, '0', STR_PAD_LEFT);

    for ($i = 1; $i <= 10; $i++) {
        $update = $whitelist->patchPlayer($server, $uuid($i), "Player{$i}", true, true);
        check($update['verified'] && $update['max_players'] === 10, 'Expected first bucket of ten');
    }
    check($console->commands === [], 'An offline server must not receive reload commands');
    check(substr_count($files->files['server.properties'], 'max-players=') === 1, 'Duplicate properties were not removed');
    check(substr_count(implode(' ', $files->writes), 'server.properties') === 1, 'Capacity was rewritten within the same bucket');

    $console->running = true;
    $update = $whitelist->patchPlayer($server, $uuid(11), 'Player11', true, true);
    check($update['verified'] && $update['max_players'] === 20 && $update['restart_required'], 'Capacity did not advance to twenty');
    check(count($update['whitelist']) === 11, 'Unrelated players were removed');
    $whitelist->patchPlayer($server, $uuid(11), 'Player11', true, true);
    check($console->commands === ['whitelist reload'], 'Repeated action caused console noise');

    $console->fail = true;
    try {
        $whitelist->patchPlayer($server, $uuid(11), 'Player11', false, true);
        throw new LogicException('A failed reload was reported as success');
    } catch (RuntimeException $error) {
        check($error->getMessage() === 'simulated Wings failure', 'Unexpected failure');
    }
    check(count($whitelist->read($server)) === 11, 'A failed reload left the whitelist partially changed');
    $console->fail = false;
    $update = $whitelist->patchPlayer($server, $uuid(11), 'Player11', false, true);
    check($update['verified'] && $update['max_players'] === 10 && count($update['whitelist']) === 10, 'Removal did not preserve other profiles');

    $files->files['whitelist.json'] = 'invalid';
    try {
        $whitelist->patchPlayer($server, $uuid(12), 'Player12', true, true);
        throw new LogicException('An invalid whitelist was overwritten');
    } catch (RuntimeException $error) {
        check($files->files['whitelist.json'] === 'invalid', 'The invalid whitelist was altered');
    }
    echo "Whitelist update cases passed\n";
}
