<?php

namespace KintareStudio\KintarePelican\Observers;

use App\Models\Server;
use KintareStudio\KintarePelican\Jobs\DispatchKintareWebhookJob;
use KintareStudio\KintarePelican\Models\KintareServerBinding;

class ServerObserver
{
    private const WATCHED_FIELDS = [
        'status',
        'node_id',
        'allocation_id',
        'memory',
        'cpu',
        'disk',
        'swap',
        'startup',
        'image',
        'egg_id',
    ];

    public function created(Server $server): void
    {
        $this->emitIfEligible('server.created', $server);
    }

    public function updated(Server $server): void
    {
        $changes = array_intersect(array_keys($server->getChanges()), self::WATCHED_FIELDS);
        if ($changes === []) {
            return;
        }

        if ($server->wasChanged('node_id')) {
            $this->emitIfEligible('server.transferred', $server, [
                'previous_node_id' => $server->getOriginal('node_id'),
                'changed_fields' => array_values($changes),
            ]);

            return;
        }

        if ($server->wasChanged('status')) {
            $this->emitIfEligible('server.status_changed', $server, [
                'previous_status' => $server->getOriginal('status'),
                'changed_fields' => array_values($changes),
            ]);

            return;
        }

        $this->emitIfEligible('server.updated', $server, [
            'changed_fields' => array_values($changes),
        ]);
    }

    public function deleting(Server $server): void
    {
        $this->emitIfEligible('server.deleted', $server);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function emitIfEligible(string $event, Server $server, array $extra = []): void
    {
        if (trim((string) config('kintare-pelican.webhook_url', '')) === '') {
            return;
        }

        $binding = KintareServerBinding::query()->where('server_id', $server->id)->first();
        if ($binding === null && !(bool) config('kintare-pelican.webhook_all_servers', false)) {
            return;
        }

        DispatchKintareWebhookJob::dispatch($event, array_merge([
            'server_id' => $server->id,
            'identifier' => $server->uuid_short,
            'uuid' => $server->uuid,
            'external_id' => $server->external_id,
            'kintare_server_id' => $binding?->kintare_server_id,
            'name' => $server->name,
            'status' => $server->status,
            'node_id' => $server->node_id,
            'allocation_id' => $server->allocation_id,
            'limits' => [
                'memory' => $server->memory,
                'cpu' => $server->cpu,
                'disk' => $server->disk,
                'swap' => $server->swap,
            ],
        ], $extra));
    }
}
