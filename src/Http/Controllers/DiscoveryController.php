<?php

namespace KintareStudio\KintarePelican\Http\Controllers;

use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use KintareStudio\KintarePelican\KintarePelicanPlugin;

class DiscoveryController extends Controller
{
    public function health(): JsonResponse
    {
        $connectionId = (string) config('kintare-pelican.connection_id', '');
        $kintareUrl = (string) config('kintare-pelican.kintare_url', '');

        return new JsonResponse([
            'ok' => true,
            'plugin' => 'kintare-pelican',
            'version' => KintarePelicanPlugin::VERSION,
            'api_version' => 1,
            'auth' => 'ed25519-mutual',
            'paired' => $connectionId !== '' && $kintareUrl !== '',
            'connection_id' => $connectionId !== '' ? $connectionId : null,
            'public_key' => (string) config('kintare-pelican.public_key', '') ?: null,
            'kintare_url' => $kintareUrl,
            'discovery_url' => (string) config('kintare-pelican.discovery_url', ''),
            'webhooks_enabled' => trim((string) config('kintare-pelican.webhook_url', '')) !== '',
            'loki_repository' => (string) config('kintare-pelican.loki_repository', 'KintareStudio/Loki'),
            'default_connector' => (string) config('kintare-pelican.auto_configure_connector', 'rcon'),
        ]);
    }

    public function discovery(): JsonResponse
    {
        $nodes = Node::query()
            ->withSum('servers as allocated_memory', 'memory')
            ->withSum('servers as allocated_disk', 'disk')
            ->withCount([
                'allocations as free_allocations_count' => fn ($query) => $query->whereNull('server_id'),
            ])
            ->get()
            ->map(function (Node $node): array {
                $memoryLimit = (int) $node->memory;
                $memoryOver = (int) $node->memory_overallocate;
                $diskLimit = (int) $node->disk;
                $diskOver = (int) $node->disk_overallocate;

                $effectiveMemory = $memoryOver === -1
                    ? null
                    : (int) floor($memoryLimit * (1 + ($memoryOver / 100)));
                $effectiveDisk = $diskOver === -1
                    ? null
                    : (int) floor($diskLimit * (1 + ($diskOver / 100)));

                $usedMemory = (int) ($node->allocated_memory ?? 0);
                $usedDisk = (int) ($node->allocated_disk ?? 0);

                $freePorts = Allocation::query()
                    ->where('node_id', $node->id)
                    ->whereNull('server_id')
                    ->orderBy('port')
                    ->limit(250)
                    ->get(['id', 'ip', 'alias', 'port'])
                    ->map(fn (Allocation $allocation): array => [
                        'id' => $allocation->id,
                        'ip' => $allocation->ip,
                        'alias' => $allocation->alias,
                        'port' => $allocation->port,
                    ])
                    ->values()
                    ->all();

                return [
                    'id' => $node->id,
                    'uuid' => $node->uuid,
                    'name' => $node->name,
                    'fqdn' => $node->fqdn,
                    'scheme' => $node->scheme,
                    'public' => (bool) $node->public,
                    'maintenance_mode' => (bool) $node->maintenance_mode,
                    'memory' => $memoryLimit,
                    'memory_overallocate' => $memoryOver,
                    'allocated_memory' => $usedMemory,
                    'available_memory' => $effectiveMemory === null ? null : max(0, $effectiveMemory - $usedMemory),
                    'disk' => $diskLimit,
                    'disk_overallocate' => $diskOver,
                    'allocated_disk' => $usedDisk,
                    'available_disk' => $effectiveDisk === null ? null : max(0, $effectiveDisk - $usedDisk),
                    'free_allocations_count' => (int) ($node->free_allocations_count ?? 0),
                    'free_allocations' => $freePorts,
                ];
            })
            ->values()
            ->all();

        $eggs = Egg::query()
            ->with('variables')
            ->get()
            ->map(fn (Egg $egg): array => [
                'id' => $egg->id,
                'uuid' => $egg->uuid,
                'name' => $egg->name,
                'author' => $egg->author,
                'startup' => $egg->startup,
                'docker_images' => $egg->docker_images ?? [],
                'features' => $egg->features ?? [],
                'variables' => $egg->variables->map(fn ($variable): array => [
                    'id' => $variable->id,
                    'name' => $variable->name,
                    'env_variable' => $variable->env_variable,
                    'default_value' => $variable->default_value,
                    'user_viewable' => (bool) $variable->user_viewable,
                    'user_editable' => (bool) $variable->user_editable,
                    'rules' => $variable->rules,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return new JsonResponse([
            'nodes' => $nodes,
            'eggs' => $eggs,
        ]);
    }
}
