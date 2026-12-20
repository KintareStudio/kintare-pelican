<?php

namespace KintareStudio\KintarePelican\Services;

use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Keeps a Minecraft whitelist in sync using the game's own `whitelist add|remove` commands
 * while the server runs (so the change is live), and verifies the result by reading
 * whitelist.json back. An offline server gets the file written directly.
 */
class WhitelistService
{
    private const FILE = 'whitelist.json';

    public function __construct(
        private readonly DaemonFileRepository $daemonFileRepository,
        private readonly ConsoleBridgeService $console,
        private readonly ConnectorSetupService $connector,
    ) {}

    /**
     * @return array<int, array{uuid: string, name: string}>
     */
    public function read(Server $server): array
    {
        try {
            $raw = $this->daemonFileRepository->setServer($server)->getContent(self::FILE, 5 * 1024 * 1024);
        } catch (FileNotFoundException) {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new RuntimeException('The Minecraft whitelist file is invalid.');
        }

        $entries = [];
        foreach ($decoded as $entry) {
            if (!is_array($entry) || !isset($entry['name'])) {
                continue;
            }
            $entries[] = [
                'uuid' => $this->uuid((string) ($entry['uuid'] ?? '')),
                'name' => (string) $entry['name'],
            ];
        }

        return $entries;
    }

    /**
     * @param  array<int, array{uuid?: string|null, name: string}>  $desired
     * @return array<string, mixed>
     */
    public function sync(Server $server, array $desired, bool $enforce = true): array
    {
        return Cache::lock("kintare-pelican:whitelist:{$server->id}", 120)
            ->block(5, fn (): array => $this->syncLocked($server, $desired, $enforce));
    }

    private function syncLocked(Server $server, array $desired, bool $enforce): array
    {
        $wanted = [];
        foreach ($desired as $entry) {
            $name = trim((string) ($entry['name'] ?? ''));
            if ($name === '' || !preg_match('/^[A-Za-z0-9_.]{1,32}$/', $name)) {
                throw new RuntimeException("Invalid player name '{$name}'.");
            }
            $wanted[strtolower($name)] = [
                'uuid' => $this->uuid((string) ($entry['uuid'] ?? '')),
                'name' => $name,
            ];
        }

        $current = [];
        foreach ($this->read($server) as $entry) {
            $current[strtolower($entry['name'])] = $entry;
        }

        $toAdd = array_diff_key($wanted, $current);
        $toRemove = array_diff_key($current, $wanted);

        $live = $this->console->isRunning($server);
        if ($live) {
            foreach ($toAdd as $entry) {
                $this->console->execute($server, 'whitelist add ' . $entry['name'], 600);
            }
            foreach ($toRemove as $entry) {
                $this->console->execute($server, 'whitelist remove ' . $entry['name'], 600);
            }
            if ($enforce) {
                $this->console->execute($server, 'whitelist on', 400);
            }
            $this->console->execute($server, 'whitelist reload', 400);
        } elseif ($toAdd !== [] || $toRemove !== []) {
            $this->write($server, array_values($wanted));
        }

        $actual = [];
        foreach ($this->read($server) as $entry) {
            $actual[strtolower($entry['name'])] = $entry;
        }
        $missing = array_keys(array_diff_key($wanted, $actual));
        $extra = array_keys(array_diff_key($actual, $wanted));

        return [
            'live' => $live,
            'added' => array_values(array_map(fn (array $e): string => $e['name'], $toAdd)),
            'removed' => array_values(array_map(fn (array $e): string => $e['name'], $toRemove)),
            'verified' => $missing === [] && $extra === [],
            'missing' => $missing,
            'extra' => $extra,
            'whitelist' => array_values($actual),
        ];
    }

    /** Update exactly one entry, keeping the remaining allowlist intact. */
    public function patchPlayer(Server $server, string $uuid, string $name, bool $allowed, bool $manageCapacity): array
    {
        return Cache::lock("kintare-pelican:whitelist:{$server->id}", 30)
            ->block(5, function () use ($server, $uuid, $name, $allowed, $manageCapacity): array {
                $uuid = $this->uuid($uuid);
                $before = array_column($this->read($server), null, 'uuid');
                $wanted = $before;
                if ($allowed) {
                    $wanted[$uuid] = ['uuid' => $uuid, 'name' => $name];
                } else {
                    unset($wanted[$uuid]);
                }

                $live = $this->console->isRunning($server);
                if ($before !== $wanted) {
                    $this->write($server, array_values($wanted));
                    if ($live) {
                        try {
                            $this->console->execute($server, 'whitelist reload', 1200);
                        } catch (\Throwable $error) {
                            // Leave the old file in place so a retry can apply the edit again.
                            $this->write($server, array_values($before));
                            throw $error;
                        }
                    }
                }
                $actual = array_column($this->read($server), null, 'uuid');
                $verified = $actual === $wanted;
                $capacity = $verified && $manageCapacity ? $this->stageCapacity($server, count($actual)) : null;

                return [
                    'live' => $live,
                    'verified' => $verified,
                    'whitelist' => array_values($actual),
                    'max_players' => $capacity['value'] ?? null,
                    'restart_required' => $live && ($capacity['changed'] ?? false),
                ];
            });
    }

    /** @return array{value: int, changed: bool} */
    private function stageCapacity(Server $server, int $players): array
    {
        $files = $this->daemonFileRepository->setServer($server);
        try {
            $properties = $files->getContent('server.properties', 512 * 1024);
        } catch (FileNotFoundException) {
            $properties = '';
        }
        $capacity = max(1, intdiv($players + 9, 10)) * 10;
        preg_match_all('/^\s*max-players\s*[=:]\s*([^\r\n]*)/m', $properties, $matches);
        $current = array_slice($matches[1], -1)[0] ?? null;
        $changed = $current === null || trim($current) !== (string) $capacity;
        if ($changed) {
            $files->putContent('server.properties', $this->connector->applyProperties($properties, ['max-players' => (string) $capacity]));
        }

        return ['value' => $capacity, 'changed' => $changed];
    }

    /**
     * @param  array<int, array{uuid: string, name: string}>  $entries
     */
    private function write(Server $server, array $entries): void
    {
        foreach ($entries as $entry) {
            if (!preg_match('/^[0-9a-f]{32}$/D', $entry['uuid'])) {
                throw new RuntimeException("A 32-character uuid is required to write '{$entry['name']}' while the server is offline.");
            }
        }

        $payload = array_map(fn (array $e): array => [
            'uuid' => $this->dashed($e['uuid']),
            'name' => $e['name'],
        ], $entries);

        $this->daemonFileRepository
            ->setServer($server)
            ->putContent(self::FILE, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    }

    private function uuid(string $value): string
    {
        return strtolower(str_replace('-', '', trim($value)));
    }

    private function dashed(string $uuid): string
    {
        if (strlen($uuid) !== 32) {
            return $uuid;
        }

        return substr($uuid, 0, 8) . '-' . substr($uuid, 8, 4) . '-' . substr($uuid, 12, 4)
            . '-' . substr($uuid, 16, 4) . '-' . substr($uuid, 20);
    }
}
