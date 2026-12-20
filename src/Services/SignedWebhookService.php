<?php

namespace KintareStudio\KintarePelican\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use KintareStudio\KintarePelican\KintarePelicanPlugin;
use RuntimeException;

class SignedWebhookService
{
    public function __construct(private readonly Ed25519Service $ed25519) {}

    public function configured(): bool
    {
        return $this->setting('webhook_url') !== ''
            && $this->setting('connection_id') !== ''
            && $this->setting('private_key') !== '';
    }

    public function send(string $event, array $payload = []): Response
    {
        if (!$this->configured()) {
            throw new RuntimeException('Pair this panel with Kintare Accounts first.');
        }

        $connection = $this->setting('connection_id');
        $delivery = (string) Str::uuid();
        $timestamp = (string) time();
        $body = json_encode([
            'event' => $event,
            'connection_id' => $connection,
            'delivery_id' => $delivery,
            'timestamp' => (int) $timestamp,
            'data' => $payload,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $signature = $this->ed25519->signDetached("{$timestamp}.{$body}", $this->setting('private_key'));

        return Http::timeout(10)
            ->withoutRedirecting()
            ->withHeaders([
                'User-Agent' => 'kintare-pelican/' . KintarePelicanPlugin::VERSION,
                'X-Kintare-Connection-Id' => $connection,
                'X-Kintare-Event' => $event,
                'X-Kintare-Delivery' => $delivery,
                'X-Kintare-Timestamp' => $timestamp,
                'X-Kintare-Signature' => "ed25519={$signature}",
            ])
            ->withBody($body, 'application/json')
            ->post($this->setting('webhook_url'))
            ->throw();
    }

    private function setting(string $key): string
    {
        return trim((string) config("kintare-pelican.{$key}", ''));
    }
}
