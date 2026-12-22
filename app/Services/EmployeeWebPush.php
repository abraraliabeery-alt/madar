<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use phpseclib3\Crypt\EC;
use Illuminate\Http\Client\Response;

class EmployeeWebPush
{
    public static function validEndpoint(string $endpoint): bool
    {
        $url = parse_url($endpoint);
        if (!$url || ($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['pass']) || isset($url['port']) || isset($url['fragment']) || empty($url['path'])) {
            return false;
        }
        $host = strtolower($url['host'] ?? '');
        return in_array($host, ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'], true)
            || str_ends_with($host, '.notify.windows.com') || str_ends_with($host, '.push.apple.com');
    }

    public static function keyPath(): string
    {
        return storage_path('app/private/employee-push.pem');
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public function publicKey(): ?string
    {
        if (!is_file(self::keyPath())) {
            return null;
        }
        return self::encode(EC::loadPrivateKey(file_get_contents(self::keyPath()))->getPublicKey()->getEncodedCoordinates());
    }

    public function send(string $endpoint): Response
    {
        if (!self::validEndpoint($endpoint)) {
            throw new \InvalidArgumentException('Unsupported push service');
        }
        $key = EC::loadPrivateKey(file_get_contents(self::keyPath()))->withHash('sha256')->withSignatureFormat('IEEE');
        $claims = ['aud' => 'https://'.parse_url($endpoint, PHP_URL_HOST), 'exp' => time() + 3600, 'sub' => 'mailto:'.config('mail.from.address')];
        $token = self::encode('{"typ":"JWT","alg":"ES256"}').'.'.self::encode(json_encode($claims, JSON_THROW_ON_ERROR));
        $jwt = $token.'.'.self::encode($key->sign($token));
        $public = self::encode($key->getPublicKey()->getEncodedCoordinates());
        return Http::withoutRedirecting()->timeout(8)->withHeaders([
            'Authorization' => 'vapid t='.$jwt.', k='.$public, 'TTL' => '3600',
        ])->withBody('', 'application/octet-stream')->post($endpoint);
    }
}
