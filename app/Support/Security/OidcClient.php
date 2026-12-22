<?php

namespace App\Support\Security;

use App\Models\Security\FacilitySecuritySetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Crypt\RSA;

/**
 * OpenID Connect authorization-code flow (with PKCE, state and nonce) against the company's own
 * identity provider: Microsoft Entra ID, Google Workspace or any standard OIDC issuer.
 */
final class OidcClient
{
    public function __construct(private FacilitySecuritySetting $settings)
    {
    }

    public function discovery(): array
    {
        $issuer = $this->settings->issuer();
        if (!$issuer) {
            throw new OidcException('SSO is not configured');
        }

        return Cache::remember('oidc:discovery:' . sha1($issuer), 3600, function () use ($issuer) {
            $doc = Http::timeout(10)->acceptJson()->get($issuer . '/.well-known/openid-configuration')->throw()->json();
            foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri', 'issuer'] as $k) {
                if (empty($doc[$k]) || ($k !== 'issuer' && !str_starts_with($doc[$k], 'https://'))) {
                    throw new OidcException('Invalid discovery document: ' . $k);
                }
            }

            return $doc;
        });
    }

    /** @return array{url: string, state: string, nonce: string, verifier: string} */
    public function authorizationRequest(string $redirectUri, ?string $loginHint = null): array
    {
        $doc = $this->discovery();
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $params = [
            'response_type' => 'code',
            'client_id' => $this->settings->sso_client_id,
            'redirect_uri' => $redirectUri,
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ];
        if ($loginHint) {
            $params['login_hint'] = $loginHint;
        }
        if ($this->settings->sso_provider === 'google' && $this->settings->sso_tenant) {
            $params['hd'] = $this->settings->sso_tenant;
        }

        return ['url' => $doc['authorization_endpoint'] . '?' . http_build_query($params), 'state' => $state, 'nonce' => $nonce, 'verifier' => $verifier];
    }

    /** Exchanges the code and returns the verified ID-token claims. */
    public function finish(string $code, string $redirectUri, string $verifier, string $nonce): array
    {
        $doc = $this->discovery();
        $res = Http::timeout(15)->asForm()->acceptJson()->post($doc['token_endpoint'], [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $this->settings->sso_client_id,
            'client_secret' => $this->settings->sso_client_secret,
            'code_verifier' => $verifier,
        ]);
        if (!$res->successful() || !is_string($res->json('id_token'))) {
            // the IdP's error code only, never the request (it carries the client secret)
            throw new OidcException('Token exchange failed: ' . ($res->json('error') ?? $res->status()));
        }

        return $this->verifyIdToken($res->json('id_token'), $nonce);
    }

    public function verifyIdToken(string $jwt, string $nonce): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new OidcException('Malformed ID token');
        }
        [$h, $p, $s] = $parts;
        $header = json_decode(self::b64($h), true);
        $claims = json_decode(self::b64($p), true);
        if (!is_array($header) || !is_array($claims)) {
            throw new OidcException('Malformed ID token');
        }
        if (($header['alg'] ?? '') !== 'RS256') {
            throw new OidcException('Unsupported signing algorithm');
        }
        $key = $this->signingKey($header['kid'] ?? null);
        $ok = $key->withPadding(RSA::SIGNATURE_PKCS1)->withHash('sha256')->verify($h . '.' . $p, self::b64($s));
        if (!$ok) {
            throw new OidcException('Bad ID token signature');
        }

        $doc = $this->discovery();
        $now = time();
        $aud = (array) ($claims['aud'] ?? []);
        $checks = [
            'issuer' => ($claims['iss'] ?? null) === $doc['issuer'],
            'audience' => in_array($this->settings->sso_client_id, $aud, true) && (count($aud) === 1 || ($claims['azp'] ?? null) === $this->settings->sso_client_id),
            'expiry' => isset($claims['exp']) && $claims['exp'] + 120 >= $now,
            'issued_at' => !isset($claims['iat']) || $claims['iat'] - 300 <= $now,
            'nonce' => isset($claims['nonce']) && hash_equals($nonce, (string) $claims['nonce']),
            'subject' => !empty($claims['sub']),
        ];
        if ($this->settings->sso_provider === 'entra') {
            $checks['tenant'] = strcasecmp((string) ($claims['tid'] ?? ''), (string) $this->settings->sso_tenant) === 0;
        }
        if ($this->settings->sso_provider === 'google') {
            $checks['workspace_domain'] = strcasecmp((string) ($claims['hd'] ?? ''), (string) $this->settings->sso_tenant) === 0;
        }
        foreach ($checks as $name => $passed) {
            if (!$passed) {
                throw new OidcException('ID token check failed: ' . $name);
            }
        }

        return $claims;
    }

    /**
     * The address the IdP vouches for. Google and generic issuers must flag it verified; Entra's
     * email/UPN comes from the pinned tenant, whose domains its admin has verified.
     */
    public function verifiedEmail(array $claims): ?string
    {
        if ($this->settings->sso_provider === 'entra') {
            $email = $claims['email'] ?? $claims['preferred_username'] ?? null;
        } else {
            $verified = $claims['email_verified'] ?? false;
            $email = ($verified === true || $verified === 'true') ? ($claims['email'] ?? null) : null;
        }

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : null;
    }

    private function signingKey(?string $kid): RSA\PublicKey
    {
        $doc = $this->discovery();
        $find = function (bool $fresh) use ($doc, $kid) {
            $cacheKey = 'oidc:jwks:' . sha1($doc['jwks_uri']);
            if ($fresh) {
                Cache::forget($cacheKey);
            }
            $keys = Cache::remember($cacheKey, 3600, fn () => Http::timeout(10)->acceptJson()->get($doc['jwks_uri'])->throw()->json('keys') ?? []);
            foreach ($keys as $k) {
                if (($k['kty'] ?? '') === 'RSA' && ($kid === null || ($k['kid'] ?? null) === $kid) && (($k['use'] ?? 'sig') === 'sig')) {
                    return $k;
                }
            }

            return null;
        };
        $jwk = $find(false) ?? $find(true);   // keys rotate: refetch once on an unknown kid
        if (!$jwk) {
            throw new OidcException('Unknown signing key');
        }

        return PublicKeyLoader::load(json_encode(['kty' => 'RSA', 'n' => $jwk['n'], 'e' => $jwk['e']]));
    }

    private static function b64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
    }
}
