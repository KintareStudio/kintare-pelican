<?php

namespace KintareStudio\KintarePelican\Services;

use App\Models\Server;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to a running Minecraft server through the Wings console (stdin + log tail).
 *
 * Nothing here opens a network port on the game server: the panel already holds an
 * authenticated channel to Wings, so Kintare gets RCON-equivalent control (commands, player
 * list, whitelist) without exposing rcon.port or the management server port.
 */
class ConsoleBridgeService
{
    private const LOG_LINES = 300;

    public function isRunning(Server $server): bool
    {
        $details = Http::daemon($server->node)
            ->get("/api/servers/{$server->uuid}")
            ->throw()
            ->json();

        return ($details['state'] ?? null) === 'running';
    }

    /**
     * Send a console command and return the console lines it produced.
     *
     * @return array{output: string, lines: array<int, string>}
     */
    public function execute(Server $server, string $command, int $waitMs = 800): array
    {
        if (!$this->isRunning($server)) {
            throw new RuntimeException('Server is not running.');
        }

        $before = $this->recentLogs($server);

        Http::daemon($server->node)
            ->post("/api/servers/{$server->uuid}/commands", ['commands' => [$command]])
            ->throw();

        $waitMs = max(100, min($waitMs, 5000));
        $deadline = microtime(true) + ($waitMs / 1000);
        $new = [];
        do {
            usleep(150_000);
            $new = $this->newLines($before, $this->recentLogs($server));
        } while ($new === [] && microtime(true) < $deadline);

        // Let multi-line replies finish flushing before the final read.
        if ($new !== []) {
            usleep(150_000);
            $new = $this->newLines($before, $this->recentLogs($server));
        }

        $lines = array_map(fn (string $line): string => $this->clean($line), $new);

        return [
            'output' => implode("\n", $lines),
            'lines' => $lines,
        ];
    }

    /**
     * @return array{online: int, max: int|null, players: array<int, array{name: string, uuid: string|null}>}
     */
    public function players(Server $server): array
    {
        $result = $this->execute($server, 'list uuids', 1500);
        $text = $result['output'];

        $players = [];
        if (preg_match_all('/([A-Za-z0-9_.]{1,32}) \(([0-9a-fA-F-]{32,36})\)/', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $players[strtolower($match[1])] = [
                    'name' => $match[1],
                    'uuid' => strtolower(str_replace('-', '', $match[2])),
                ];
            }
        }

        $online = count($players);
        $max = null;
        if (preg_match('/There are (\d+)(?:\s+of a max of\s+|\s*\/\s*)(\d+)/i', $text, $counts)) {
            $online = (int) $counts[1];
            $max = (int) $counts[2];
        }

        return [
            'online' => $online,
            'max' => $max,
            'players' => array_values($players),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function recentLogs(Server $server, ?int $timeout = null): array
    {
        $client = Http::daemon($server->node);
        if ($timeout !== null) {
            $client->connectTimeout(min($timeout, 2))->timeout($timeout);
        }
        $response = $client->get("/api/servers/{$server->uuid}/logs", ['size' => self::LOG_LINES])
            ->throw()
            ->json();

        $data = $response['data'] ?? [];

        return is_array($data) ? array_values(array_map('strval', $data)) : [];
    }

    /**
     * Lines present in $after but not in $before. The log window is capped, so the old tail
     * is aligned against the head of the new one instead of comparing line counts.
     *
     * @param  array<int, string>  $before
     * @param  array<int, string>  $after
     * @return array<int, string>
     */
    private function newLines(array $before, array $after): array
    {
        $beforeCount = count($before);
        for ($start = 0; $start <= $beforeCount; $start++) {
            $overlap = $beforeCount - $start;
            if ($overlap > count($after)) {
                continue;
            }
            if (array_slice($before, $start) === array_slice($after, 0, $overlap)) {
                return array_slice($after, $overlap);
            }
        }

        return $after;
    }

    private function clean(string $line): string
    {
        $line = preg_replace('/\x1b\[[0-9;?]*[ -\/]*[@-~]/', '', $line) ?? $line;
        $line = preg_replace('/^\s*(?:\[[^\]]*\]\s*)+(?:\[[^\]]*\]\s*)?:?\s*/', '', $line) ?? $line;
        $line = preg_replace('/^\[?\d{2}:\d{2}:\d{2}[^\]:]*\]?:?\s*/', '', $line) ?? $line;

        return trim($line);
    }
}
