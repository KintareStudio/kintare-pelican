<?php

namespace KintareStudio\KintarePelican\Services;

use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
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
        if (!is_array($decoded)) {
            return [];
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

    /**
     * @param  array<int, array{uuid: string, name: string}>  $entries
     */
    private function write(Server $server, array $entries): void
    {
        foreach ($entries as $entry) {
            if (strlen($entry['uuid']) !== 32) {
                throw new RuntimeException("A 32-character uuid is required to write '{$entry['name']}' while the server is offline.");
            }
        }

        $payload = array_map(fn (array $e): array => [
            'uuid' => $this->dashed($e['uuid']),
            'name' => $e['name'],
        ], $entries);

        $this->daemonFileRepository
            ->setServer($server)
            ->putContent(self::FILE, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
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
