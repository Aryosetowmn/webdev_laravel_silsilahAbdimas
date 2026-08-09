<?php

namespace App\Services;

use App\Models\User;
use InvalidArgumentException;

class JwtAuthService
{
    private string $secret;

    public function __construct()
    {
        $secret = config('app.key') ?: 'base64:fallbackSecretKeyForJwtTokenService12345=';
        if (str_starts_with($secret, 'base64:')) {
            $secret = base64_decode(substr($secret, 7));
        }
        $this->secret = $secret;
    }

    public function generateToken(User $user, array $abilities = ['profile:self', 'family:read', 'family:manage'], ?int $ttlMinutes = null): string
    {
        $ttl = $ttlMinutes ?? (int) config('sanctum.expiration', 1440);
        $issuedAt = time();
        $expiresAt = $ttl > 0 ? $issuedAt + ($ttl * 60) : null;

        $header = [
            'alg' => 'HS256',
            'typ' => 'JWT',
        ];

        $payload = [
            'sub' => (int) $user->getKey(),
            'name' => (string) $user->full_name,
            'abilities' => $abilities,
            'iat' => $issuedAt,
        ];

        if ($expiresAt !== null) {
            $payload['exp'] = $expiresAt;
        }

        $base64UrlHeader = $this->base64UrlEncode((string) json_encode($header));
        $base64UrlPayload = $this->base64UrlEncode((string) json_encode($payload));

        $signature = hash_hmac('sha256', "{$base64UrlHeader}.{$base64UrlPayload}", $this->secret, true);
        $base64UrlSignature = $this->base64UrlEncode($signature);

        return "{$base64UrlHeader}.{$base64UrlPayload}.{$base64UrlSignature}";
    }

    public function decodeAndVerify(string $token): ?array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 3) {
            return null;
        }

        [$base64UrlHeader, $base64UrlPayload, $base64UrlSignature] = $parts;

        $signature = $this->base64UrlDecode($base64UrlSignature);
        $expectedSignature = hash_hmac('sha256', "{$base64UrlHeader}.{$base64UrlPayload}", $this->secret, true);

        if (! hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $payloadJson = $this->base64UrlDecode($base64UrlPayload);
        $payload = json_decode($payloadJson, true);

        if (! is_array($payload) || ! isset($payload['sub'])) {
            return null;
        }

        if (isset($payload['exp']) && time() >= (int) $payload['exp']) {
            return null;
        }

        return $payload;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
