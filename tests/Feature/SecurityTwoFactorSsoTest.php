<?php

namespace Tests\Feature;

use App\Models\Facility;
use App\Models\Security\FacilitySecuritySetting;
use App\Models\Security\SsoIdentity;
use App\Models\Security\TwoFactorCredential;
use App\Models\User;
use App\Support\Security\Totp;
use App\Support\Security\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use phpseclib3\Crypt\RSA;
use Tests\TestCase;

/** TOTP two-factor (enrolment, challenge, recovery, company policy) and OIDC single sign-on. */
class SecurityTwoFactorSsoTest extends TestCase
{
    use RefreshDatabase;

    private const TENANT = '11111111-2222-3333-4444-555555555555';

    private User $owner;
    private Facility $facility;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->makeFacilityUser();
        $this->facility = $this->owner->facilities()->firstOrFail();
        $this->facility->update(['owner_user_id' => $this->owner->id]);
        $this->owner->forceFill(['email' => 'owner@acme.sa'])->save();
    }

    private function enable(User $user): string
    {
        $cred = TwoFactor::begin($user);
        $this->assertNotNull(TwoFactor::confirm($user, Totp::at($cred->secret, Totp::step())));

        return $cred->fresh()->secret;
    }

    // ---- TOTP ---------------------------------------------------------------------------

    public function test_totp_matches_rfc_6238_vectors_and_refuses_replay(): void
    {
        $seed = '12345678901234567890';
        $this->assertSame('94287082', Totp::at($seed, intdiv(59, 30), 8, 'sha1', true));
        $this->assertSame('07081804', Totp::at($seed, intdiv(1111111109, 30), 8, 'sha1', true));
        $this->assertSame('89005924', Totp::at($seed, intdiv(1234567890, 30), 8, 'sha1', true));

        $secret = Totp::newSecret();
        $now = 1_700_000_000;
        $code = Totp::at($secret, Totp::step($now));
        $step = Totp::verify($secret, $code, null, 1, $now);
        $this->assertSame(Totp::step($now), $step);
        $this->assertNull(Totp::verify($secret, $code, $step, 1, $now));               // same code again
        $this->assertNotNull(Totp::verify($secret, $code, null, 1, $now + 30));        // one step of drift is fine
        $this->assertNull(Totp::verify($secret, $code, null, 1, $now + 120));          // old code
    }

    // ---- enrolment and sign-in ----------------------------------------------------------

    public function test_user_enrols_with_qr_and_gets_one_time_recovery_codes(): void
    {
        $this->actingAs($this->owner)->get(route('two-factor.setup'))->assertOk()->assertSee('<svg', false);
        $cred = TwoFactorCredential::where('user_id', $this->owner->id)->firstOrFail();
        $this->assertNotSame($cred->secret, DB::table('user_two_factor')->where('id', $cred->id)->value('secret'));   // encrypted at rest

        $this->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $res = $this->post(route('two-factor.confirm'), ['code' => Totp::at($cred->secret, Totp::step())])->assertRedirect(route('two-factor.recovery'));
        $codes = $res->getSession()->get('two_factor_recovery_codes');
        $this->assertCount(TwoFactor::RECOVERY_CODES, $codes);
        $this->assertTrue($this->owner->fresh()->two_factor_enabled);
        $this->get(route('two-factor.recovery'))->assertOk()->assertSee($codes[0]);
    }

    public function test_sign_in_asks_for_the_code_once_per_session(): void
    {
        $secret = $this->enable($this->owner);
        $this->actingAs($this->owner->fresh());

        $this->get(route('facility.dashboard'))->assertRedirect(route('two-factor.challenge'));
        $this->getJson(route('facility.dashboard'))->assertStatus(403)->assertJson(['two_factor_required' => true]);
        $this->post(route('two-factor.verify'), ['code' => '123456'])->assertSessionHasErrors('code');

        $this->post(route('two-factor.verify'), ['code' => Totp::at($secret, Totp::step() + 1)])->assertRedirect(route('facility.dashboard'));
        $this->get(route('facility.dashboard'))->assertOk();

        // a new sign-in asks again
        Auth::logout();
        Auth::login($this->owner->fresh());
        $this->get(route('facility.dashboard'))->assertRedirect(route('two-factor.challenge'));
    }

    public function test_recovery_code_works_once_and_attempts_are_rate_limited(): void
    {
        TwoFactor::begin($this->owner);
        $cred = TwoFactorCredential::where('user_id', $this->owner->id)->first();
        $codes = TwoFactor::confirm($this->owner, Totp::at($cred->secret, Totp::step()));
        $this->actingAs($this->owner->fresh());

        $this->post(route('two-factor.verify'), ['code' => strtolower($codes[0])])->assertRedirect();
        $this->assertTrue(TwoFactor::passed($this->owner));
        $this->assertSame(TwoFactor::RECOVERY_CODES - 1, TwoFactor::remainingRecoveryCodes($this->owner));
        session()->forget(TwoFactor::SESSION_KEY);
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.verify'), ['code' => '000000']);
        }
        $this->post(route('two-factor.verify'), ['code' => $codes[1]])->assertSessionHasErrors('code');
        $this->assertFalse(TwoFactor::passed($this->owner));
    }

    public function test_company_can_require_two_factor_for_its_team(): void
    {
        $member = $this->makeUser('facility');
        $member->facilities()->attach($this->facility->id);
        FacilitySecuritySetting::create(['facility_id' => $this->facility->id, 'require_two_factor' => true]);

        $this->actingAs($member)->get(route('facility.dashboard'))->assertRedirect(route('two-factor.setup'));
        $this->get(route('two-factor.setup'))->assertOk();

        $secret = $this->enable($member);
        $this->actingAs($member->fresh());
        TwoFactor::markPassed($member);
        $this->post(route('two-factor.disable'), ['code' => Totp::at($secret, Totp::step() + 1)])->assertSessionHas('error');
        $this->assertTrue(TwoFactor::enabled($member));

        // someone outside the company is not affected
        $other = $this->makeFacilityUser();
        $this->actingAs($other)->get(route('two-factor.challenge'))->assertRedirect();
        $this->assertFalse(TwoFactor::requiredFor($other));
    }

    public function test_company_security_settings_are_validated_and_secret_encrypted(): void
    {
        $this->actingAs($this->owner)->get(route('facility.security.index'))->assertOk()->assertSee(route('sso.callback'));

        $base = ['sso_provider' => 'entra', 'sso_tenant' => self::TENANT, 'sso_client_id' => 'app-id', 'sso_client_secret' => 's3cret-value', 'sso_enabled' => 1, 'sso_satisfies_two_factor' => 1];
        $this->post(route('facility.security.update'), $base + ['sso_domains' => 'gmail.com'])->assertSessionHasErrors('sso_domains');
        $this->post(route('facility.security.update'), ['sso_provider' => 'entra', 'sso_tenant' => 'common', 'sso_client_id' => 'x', 'sso_client_secret' => 'y', 'sso_domains' => 'acme.sa', 'sso_enabled' => 1])
            ->assertSessionHasErrors('sso_enabled');   // "common" would accept any Microsoft tenant
        $this->post(route('facility.security.update'), $base + ['sso_domains' => 'acme.sa, @Acme.com.sa', 'require_two_factor' => 1])->assertSessionHas('success');

        $s = FacilitySecuritySetting::where('facility_id', $this->facility->id)->firstOrFail();
        $this->assertSame(['acme.sa', 'acme.com.sa'], $s->sso_domains);
        $this->assertTrue($s->ssoReady());
        $this->assertSame('s3cret-value', $s->sso_client_secret);
        $this->assertStringNotContainsString('s3cret', (string) DB::table('facility_security_settings')->where('id', $s->id)->value('sso_client_secret'));

        // blank secret keeps the stored one
        $this->post(route('facility.security.update'), array_merge($base, ['sso_client_secret' => '', 'sso_domains' => 'acme.sa']));
        $this->assertSame('s3cret-value', $s->fresh()->sso_client_secret);

        // another company cannot claim the same domain
        $other = $this->makeFacilityUser();
        $other->facilities()->first()->update(['owner_user_id' => $other->id]);
        $this->actingAs($other)->post(route('facility.security.update'), $base + ['sso_domains' => 'acme.sa'])->assertSessionHasErrors('sso_domains');

        // a team member without settings permission cannot open it
        $member = $this->makeUser('facility');
        $member->facilities()->attach($this->facility->id);
        $this->assertContains($this->actingAs($member)->get(route('facility.security.index'))->status(), [302, 403]);
    }

    // ---- single sign-on -----------------------------------------------------------------

    private RSA\PrivateKey $key;

    private function configureSso(string $provider = 'entra'): FacilitySecuritySetting
    {
        $this->key = RSA::createKey(2048);
        $jwk = json_decode($this->key->getPublicKey()->toString('JWK'), true)['keys'][0];
        $issuer = $provider === 'entra' ? 'https://login.microsoftonline.com/' . self::TENANT . '/v2.0' : 'https://accounts.google.com';
        Http::fake([
            $issuer . '/.well-known/openid-configuration' => Http::response([
                'issuer' => $issuer, 'authorization_endpoint' => 'https://idp.test/authorize',
                'token_endpoint' => 'https://idp.test/token', 'jwks_uri' => 'https://idp.test/keys',
            ]),
            'https://idp.test/keys' => Http::response(['keys' => [$jwk + ['kid' => 'k1', 'use' => 'sig']]]),
            'https://idp.test/token' => fn () => Http::response(['id_token' => $this->idToken, 'access_token' => 'x']),
        ]);

        return FacilitySecuritySetting::create([
            'facility_id' => $this->facility->id, 'sso_enabled' => true, 'sso_provider' => $provider,
            'sso_client_id' => 'app-id', 'sso_client_secret' => 'secret', 'sso_tenant' => $provider === 'entra' ? self::TENANT : 'acme.sa',
            'sso_domains' => ['acme.sa'], 'sso_satisfies_two_factor' => true,
        ]);
    }

    private string $idToken = '';

    private function sign(array $claims, string $kid = 'k1'): string
    {
        $b = fn ($v) => rtrim(strtr(base64_encode(is_string($v) ? $v : json_encode($v)), '+/', '-_'), '=');
        $head = $b(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $kid]) . '.' . $b($claims);

        return $head . '.' . $b($this->key->withPadding(RSA::SIGNATURE_PKCS1)->withHash('sha256')->sign($head));
    }

    /** Starts at /sso, then returns from the IdP with an ID token built by $claims(nonce). */
    private function ssoRoundTrip(callable $claims, ?callable $tamperState = null)
    {
        $this->post(route('sso.begin'), ['email' => 'Owner@acme.sa'])->assertRedirectContains('https://idp.test/authorize');
        $pending = session('sso_pending');
        $this->idToken = $claims($pending['nonce']);

        return $this->get(route('sso.callback', ['code' => 'abc', 'state' => $tamperState ? $tamperState($pending['state']) : $pending['state']]));
    }

    private function entraClaims(string $nonce, array $over = []): array
    {
        return array_merge([
            'iss' => 'https://login.microsoftonline.com/' . self::TENANT . '/v2.0', 'aud' => 'app-id', 'sub' => 'entra-sub-1',
            'tid' => self::TENANT, 'exp' => time() + 600, 'iat' => time(), 'nonce' => $nonce, 'preferred_username' => 'owner@acme.sa',
        ], $over);
    }

    public function test_sso_signs_in_a_company_member_and_links_the_identity(): void
    {
        $this->configureSso();
        $this->enable($this->owner);   // SSO satisfies the second factor

        $this->ssoRoundTrip(fn ($n) => $this->sign($this->entraClaims($n)))->assertRedirect(route('facility.dashboard'));
        $this->assertAuthenticatedAs($this->owner);
        $this->assertTrue(TwoFactor::passed($this->owner));
        $this->assertDatabaseHas('user_sso_identities', ['facility_id' => $this->facility->id, 'subject' => 'entra-sub-1', 'user_id' => $this->owner->id]);

        // next time the linked subject is enough, even if the email changed at the IdP
        Auth::logout();
        $this->ssoRoundTrip(fn ($n) => $this->sign($this->entraClaims($n, ['preferred_username' => 'renamed@acme.sa'])))->assertRedirect(route('facility.dashboard'));
        $this->assertAuthenticatedAs($this->owner);
        $this->assertSame(1, SsoIdentity::count());
    }

    public function test_google_workspace_requires_verified_email_and_domain(): void
    {
        $this->configureSso('google');
        $google = fn ($n, $over = []) => $this->sign(array_merge(['iss' => 'https://accounts.google.com', 'aud' => 'app-id', 'sub' => 'g-1',
            'hd' => 'acme.sa', 'email' => 'owner@acme.sa', 'email_verified' => true, 'exp' => time() + 600, 'iat' => time(), 'nonce' => $n], $over));

        $this->ssoRoundTrip(fn ($n) => $google($n, ['email_verified' => false]))->assertRedirect(route('sso.start'));
        $this->assertGuest();
        $this->ssoRoundTrip(fn ($n) => $google($n, ['hd' => 'other.com']))->assertRedirect(route('sso.start'));
        $this->assertGuest();
        $this->ssoRoundTrip(fn ($n) => $google($n))->assertRedirect(route('facility.dashboard'));
        $this->assertAuthenticatedAs($this->owner);
    }

    public function test_sso_refuses_forged_or_foreign_tokens(): void
    {
        $this->configureSso();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);   // many round trips in one test
        $outsider = $this->makeFacilityUser();
        $outsider->forceFill(['email' => 'stranger@acme.sa'])->save();   // same domain, other company

        $cases = [
            'wrong audience' => fn ($n) => $this->sign($this->entraClaims($n, ['aud' => 'other-app'])),
            'other tenant' => fn ($n) => $this->sign($this->entraClaims($n, ['tid' => '99999999-2222-3333-4444-555555555555'])),
            'wrong issuer' => fn ($n) => $this->sign($this->entraClaims($n, ['iss' => 'https://evil.test'])),
            'expired' => fn ($n) => $this->sign($this->entraClaims($n, ['exp' => time() - 3600])),
            'wrong nonce' => fn ($n) => $this->sign($this->entraClaims('x' . $n)),
            'bad signature' => fn ($n) => substr($this->sign($this->entraClaims($n)), 0, -6) . 'AAAAAA',
            'unknown key' => fn ($n) => $this->sign($this->entraClaims($n), 'k-unknown'),
            'not a member' => fn ($n) => $this->sign($this->entraClaims($n, ['sub' => 'x2', 'preferred_username' => 'stranger@acme.sa'])),
            'outside domain' => fn ($n) => $this->sign($this->entraClaims($n, ['sub' => 'x3', 'preferred_username' => 'owner@evil.com'])),
        ];
        foreach ($cases as $name => $claims) {
            $this->ssoRoundTrip($claims)->assertRedirect(route('sso.start'));
            $this->assertGuest();
        }
        $this->ssoRoundTrip(fn ($n) => $this->sign($this->entraClaims($n)), fn ($s) => $s . 'x')->assertRedirect(route('sso.start'));
        $this->assertGuest();
        $this->assertSame(0, SsoIdentity::count());

        // unknown domain never reaches an IdP
        $this->post(route('sso.begin'), ['email' => 'a@unknown.sa'])->assertSessionHasErrors('email');
    }
}
