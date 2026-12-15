<?php

namespace KintareStudio\KintarePelican\Observers;

use App\Models\Subuser;
use KintareStudio\KintarePelican\Jobs\DispatchKintareWebhookJob;
use KintareStudio\KintarePelican\Models\KintareServerBinding;
use KintareStudio\KintarePelican\Models\KintareUserLink;

class SubuserObserver
{
    public function created(Subuser $subuser): void
    {
        $this->notify($subuser, 'added');
    }

    public function updated(Subuser $subuser): void
    {
        $this->notify($subuser, 'updated');
    }

    public function deleted(Subuser $subuser): void
    {
        $this->notify($subuser, 'removed');
    }

    private function notify(Subuser $subuser, string $change): void
    {
        $binding = KintareServerBinding::query()
            ->where('server_id', $subuser->server_id)
            ->first();

        if ($binding === null && !(bool) config('kintare-pelican.webhook_all_servers', false)) {
            return;
        }

        $link = KintareUserLink::query()
            ->where('user_id', $subuser->user_id)
            ->first();

        DispatchKintareWebhookJob::dispatch('server.subusers_changed', [
            'server_id' => $subuser->server_id,
            'kintare_server_id' => $binding?->kintare_server_id,
            'change' => $change,
            'pelican_user_id' => $subuser->user_id,
            'kintare_user_id' => $link?->kintare_user_id,
            'permissions' => is_array($subuser->permissions) ? array_values($subuser->permissions) : [],
        ]);
    }
}
