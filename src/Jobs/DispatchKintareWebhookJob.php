<?php

namespace KintareStudio\KintarePelican\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use KintareStudio\KintarePelican\Services\SignedWebhookService;

class DispatchKintareWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 4;

    /**
     * @var int[]
     */
    public array $backoff = [5, 15, 60];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $event,
        public readonly array $payload,
    ) {}

    public function handle(SignedWebhookService $webhook): void
    {
        if ($webhook->configured()) {
            $webhook->send($this->event, $this->payload);
        }
    }
}
