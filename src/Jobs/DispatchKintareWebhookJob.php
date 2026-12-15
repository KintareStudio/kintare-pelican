<?php

namespace KintareStudio\KintarePelican\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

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

    public function handle(): void
    {
        $url = trim((string) config('kintare-pelican.webhook_url', ''));
        if ($url === '') {
            return;
        }

        $secret = (string) config('kintare-pelican.webhook_secret', '');
        if ($secret === '') {
            $secret = (string) config('kintare-pelican.api_secret', '');
        }

        $deliveryId = (string) Str::uuid();
        $timestamp = (string) time();
        $body = json_encode([
            'event' => $this->event,
            'delivery_id' => $deliveryId,
            'timestamp' => (int) $timestamp,
            'data' => $this->payload,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $headers = [
            'Content-Type' => 'application/json',
            'User-Agent' => 'kintare-pelican/1.0',
            'X-Kintare-Event' => $this->event,
            'X-Kintare-Delivery' => $deliveryId,
            'X-Kintare-Timestamp' => $timestamp,
        ];

        if ($secret !== '') {
            $signature = hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
            $headers['X-Kintare-Webhook-Signature'] = "sha256={$signature}";
        }

        Http::timeout(10)
            ->withHeaders($headers)
            ->withBody($body, 'application/json')
            ->post($url)
            ->throw();
    }
}
