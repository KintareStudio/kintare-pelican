<?php

namespace KintareStudio\KintarePelican\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use KintareStudio\KintarePelican\Services\Ed25519Service;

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

    public function handle(Ed25519Service $ed25519): void
    {
        $url = trim((string) config('kintare-pelican.webhook_url', ''));
        $connectionId = trim((string) config('kintare-pelican.connection_id', ''));
        $privateKey = trim((string) config('kintare-pelican.private_key', ''));

        if ($url === '' || $connectionId === '' || $privateKey === '') {
            return;
        }

        $deliveryId = (string) Str::uuid();
        $timestamp = (string) time();
        $body = json_encode([
            'event' => $this->event,
            'connection_id' => $connectionId,
            'delivery_id' => $deliveryId,
            'timestamp' => (int) $timestamp,
            'data' => $this->payload,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $signature = $ed25519->signDetached("{$timestamp}.{$body}", $privateKey);

        Http::timeout(10)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'User-Agent' => 'kintare-pelican/1.0',
                'X-Kintare-Connection-Id' => $connectionId,
                'X-Kintare-Event' => $this->event,
                'X-Kintare-Delivery' => $deliveryId,
                'X-Kintare-Timestamp' => $timestamp,
                'X-Kintare-Signature' => "ed25519={$signature}",
            ])
            ->withBody($body, 'application/json')
            ->post($url)
            ->throw();
    }
}
