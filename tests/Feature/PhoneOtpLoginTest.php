<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PhoneOtpLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.authentica.api_key' => 'test-key', 'services.authentica.base_url' => 'https://authentica.test', 'services.authentica.daily_limit' => 50]);
    }

    private function fakeAuthentica(array $verify = ['status' => true], int $verifyHttp = 200, int $sendHttp = 200): void
    {
        Http::fake([
            'authentica.test/api/v2/send-otp' => Http::response(['success' => $sendHttp === 200], $sendHttp),
            'authentica.test/api/v2/verify-otp' => Http::response($verify, $verifyHttp),
        ]);
    }

    private function requestCode(string $phone = '0555123456')
    {
        return $this->post('/login/phone/otp', ['phone_number' => $phone, 'login_intent' => 'client']);
    }

    public function test_button_is_shown_only_with_a_key(): void
    {
        $this->get('/login/phone')->assertOk()->assertSee('الدخول برمز الجوال');
        config(['services.authentica.api_key' => null]);
        $this->get('/login/phone')->assertOk()->assertDontSee('الدخول برمز الجوال');
        $this->requestCode()->assertSessionHasErrors('phone_number');
    }

    public function test_existing_user_logs_in_with_a_code(): void
    {
        $this->fakeAuthentica();
        $user = $this->makeUser('client', ['phone_number' => '+966555123456']);

        $this->requestCode()->assertRedirect(route('phone.otp.verify.form'));
        $this->get('/login/phone/verify')->assertOk()->assertDontSee('name="password"', false);
        $this->post('/login/phone/verify', ['otp' => '123456'])->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->phone_verified_at);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'send-otp') && $r['phone'] === '+966555123456' && $r['method'] === 'sms' && $r->hasHeader('X-Authorization', 'test-key'));
    }

    public function test_account_stored_with_a_local_number_is_not_duplicated(): void
    {
        $this->fakeAuthentica();
        $user = $this->makeUser('client', ['phone_number' => '0555123456']);
        $this->requestCode();
        $this->post('/login/phone/verify', ['otp' => '123456']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_new_phone_gets_an_account_only_after_the_code(): void
    {
        $this->fakeAuthentica();
        $this->requestCode();
        $this->assertDatabaseMissing('users', ['phone_number' => '+966555123456']);

        $this->post('/login/phone/verify', ['otp' => '123456'])->assertSessionHasErrors('password');
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), 'verify-otp'));

        $this->post('/login/phone/verify', ['otp' => '123456', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass']);
        $this->assertAuthenticatedAs(User::where('phone_number', '+966555123456')->firstOrFail());

        // the chosen password works on the normal login
        auth()->logout();
        $this->post('/login/phone', ['phone_number' => '0555123456', 'password' => 'secret-pass']);
        $this->assertAuthenticated();
    }

    public function test_wrong_code_and_unclear_answers_are_refused(): void
    {
        $this->makeUser('client', ['phone_number' => '+966555123456']);
        foreach ([[['status' => false], 200], [['verified' => false, 'status' => true], 200], [[], 200], [['message' => 'x'], 422], [['message' => 'x'], 401], [[], 500]] as [$body, $http]) {
            Cache::flush();
            Http::swap(new \Illuminate\Http\Client\Factory());
            $this->fakeAuthentica($body, $http);
            $this->requestCode();
            $this->post('/login/phone/verify', ['otp' => '111111'])->assertSessionHasErrors('otp');
            $this->assertGuest();
        }
    }

    public function test_guessing_stops_after_five_tries(): void
    {
        $this->fakeAuthentica(['status' => false]);
        $this->makeUser('client', ['phone_number' => '+966555123456']);
        $this->requestCode();
        foreach (range(1, 7) as $i) {
            $this->post('/login/phone/verify', ['otp' => '000000']);
        }
        $this->assertCount(5, Http::recorded(fn ($r) => str_ends_with($r->url(), 'verify-otp')));
    }

    public function test_sending_is_limited(): void
    {
        $this->fakeAuthentica();
        $this->requestCode();
        $this->requestCode()->assertSessionHasErrors('phone_number');
        Http::assertSentCount(1);

        config(['services.authentica.daily_limit' => 1]);
        $this->requestCode('0555999888')->assertSessionHasErrors('phone_number');
        $this->requestCode('+14155552671')->assertSessionHasErrors('phone_number');
        Http::assertSentCount(1);
    }

    public function test_failed_send_shows_an_error_and_never_keeps_the_typed_password(): void
    {
        $this->fakeAuthentica(sendHttp: 401);
        $this->post('/login/phone/otp', ['phone_number' => '0555123456', 'password' => 'typed-secret'])
            ->assertRedirect(route('phone.otp.login.form'))->assertSessionHasErrors('phone_number');
        $this->assertNull(session()->getOldInput('password'));
    }

    public function test_verify_without_a_requested_code_goes_back(): void
    {
        $this->post('/login/phone/verify', ['otp' => '111111'])->assertRedirect(route('phone.otp.login.form'));
        $this->assertGuest();
    }
}
