<?php

namespace KintareStudio\KintarePelican\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use KintareStudio\KintarePelican\Services\Ed25519Service;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class VerifyKintareSignature
{
    public function __construct(
        private readonly Ed25519Service $ed25519,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $kintareUrl = rtrim((string) config('kintare-pelican.kintare_url', ''), '/');
        $connectionId = trim((string) config('kintare-pelican.connection_id', ''));

        if ($kintareUrl === '' || $connectionId === '') {
            return new JsonResponse([
                'error' => 'bridge_not_paired',
                'message' => 'Kintare Bridge is not paired yet. Paste a ktp_pair_ token in Pelican Plugin Settings.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $jwt = $request->bearerToken();
        if (!is_string($jwt) || $jwt === '') {
            return $this->unauthorized('Missing Authorization Bearer EdDSA JWT.');
        }

        try {
            $payload = $this->ed25519->verifyJwt($jwt, $kintareUrl);
        } catch (Throwable $exception) {
            return $this->unauthorized($exception->getMessage());
        }

        if (($payload['purpose'] ?? null) !== 'pelican_bridge') {
            return $this->unauthorized('Invalid JWT purpose claim.');
        }

        if (($payload['sub'] ?? null) !== $connectionId) {
            return $this->unauthorized('JWT subject does not match paired Kintare connection.');
        }

        $expectedMethod = strtoupper($request->getMethod());
        if (isset($payload['method']) && strtoupper((string) $payload['method']) !== $expectedMethod) {
            return $this->unauthorized('JWT method claim does not match request method.');
        }

        $expectedPath = '/' . ltrim($request->path(), '/');
        if (isset($payload['path']) && ('/' . ltrim((string) $payload['path'], '/')) !== $expectedPath) {
            return $this->unauthorized('JWT path claim does not match request path.');
        }

        $expectedBodyHash = hash('sha256', $request->getContent());
        if (isset($payload['body_sha256']) && !hash_equals($expectedBodyHash, strtolower((string) $payload['body_sha256']))) {
            return $this->unauthorized('JWT body_sha256 claim does not match request body.');
        }

        return $next($request);
    }

    private function unauthorized(string $message): JsonResponse
    {
        return new JsonResponse([
            'error' => 'unauthorized',
            'message' => $message,
        ], Response::HTTP_UNAUTHORIZED);
    }
}
