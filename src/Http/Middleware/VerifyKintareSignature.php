<?php

namespace KintareStudio\KintarePelican\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyKintareSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('kintare-pelican.api_secret', '');
        if ($secret === '') {
            return new JsonResponse([
                'error' => 'bridge_not_configured',
                'message' => 'Kintare Bridge API secret is not configured in Pelican Plugin Settings.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $signature = $request->header('X-Kintare-Signature');
        $timestamp = $request->header('X-Kintare-Timestamp');

        if (is_string($signature) && $signature !== '' && is_string($timestamp) && $timestamp !== '') {
            if (!ctype_digit($timestamp)) {
                return $this->unauthorized('Invalid X-Kintare-Timestamp header.');
            }

            $ttl = max(30, (int) config('kintare-pelican.signature_ttl_seconds', 300));
            $skew = abs(time() - (int) $timestamp);
            if ($skew > $ttl) {
                return $this->unauthorized('Request signature timestamp is outside the allowed window.');
            }

            $provided = str_starts_with($signature, 'sha256=')
                ? substr($signature, 7)
                : $signature;

            $canonical = implode("\n", [
                $timestamp,
                strtoupper($request->getMethod()),
                '/' . ltrim($request->path(), '/'),
                $request->getContent(),
            ]);

            $expected = hash_hmac('sha256', $canonical, $secret);
            if (!hash_equals($expected, strtolower($provided))) {
                return $this->unauthorized('Invalid HMAC request signature.');
            }

            return $next($request);
        }

        $bearer = $request->bearerToken();
        if (is_string($bearer) && $bearer !== '' && hash_equals($secret, $bearer)) {
            return $next($request);
        }

        return $this->unauthorized('Missing or invalid Kintare Bridge credentials.');
    }

    private function unauthorized(string $message): JsonResponse
    {
        return new JsonResponse([
            'error' => 'unauthorized',
            'message' => $message,
        ], Response::HTTP_UNAUTHORIZED);
    }
}
