<?php

namespace Tests\Feature;

use App\Models\FacilityCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sign-up, login and "forgot password" by phone. */
class PhoneSignUpTest extends TestCase
{
    use RefreshDatabase;

    private function login(array $data = [])
    {
        return $this->from('/login/phone')->post('/login/phone', $data + ['phone_number' => '0555100200', 'password' => 'Secret-123']);
    }

    private function chooseType(string $type)
    {
        return $this->from('/login/phone')->post('/login/phone/type', ['login_intent' => $type]);
    }

    private function exists(): bool
    {
        return User::where('phone_number', '+966555100200')->exists();
    }

    private function enableCodes(): void
    {
        config(['services.authentica.api_key' => 'test-key', 'services.authentica.base_url' => 'https://otp.test']);
        Http::fake([
            'otp.test/api/v2/send-otp' => Http::response(['success' => true]),
            'otp.test/api/v2/verify-otp' => Http::response(['verified' => true]),
        ]);
    }

    public function test_there_is_one_link_for_login_and_sign_up(): void
    {
        $this->get('/register')->assertRedirect(route('phone.otp.login.form'));
        $this->get('/login')->assertRedirect(route('phone.otp.login.form'));
        // the account type is not asked before we know the number is new
        $this->get('/login/phone')->assertOk()->assertDontSee('login_intent', false);
    }

    public function test_new_number_chooses_the_type_in_the_next_step_then_gets_an_account(): void
    {
        $this->login()->assertRedirect(route('phone.otp.login.form'));
        $this->assertGuest();
        $this->assertFalse($this->exists());
        $this->get('/login/phone')->assertOk()->assertSee('0555100200')->assertSee('value="facility"', false)->assertSee('value="client"', false)->assertDontSee('name="password"', false);

        $this->chooseType('')->assertSessionHasErrors('login_intent');
        $this->chooseType('admin')->assertSessionHasErrors('login_intent');
        $this->assertFalse($this->exists());

        $this->chooseType('client')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs(User::where('phone_number', '+966555100200')->firstOrFail());

        // the password typed in the first step is the account's password
        $this->post('/logout');
        $this->login()->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }

    public function test_company_sign_up_reaches_the_company_dashboard(): void
    {
        $this->get('/register/facility')->assertRedirect(route('login'));
        $this->login();
        $this->get('/login/phone')->assertViewHas('type', 'facility');
        $this->chooseType('facility')->assertRedirect(route('facility.onboarding.create'));
        $user = User::where('phone_number', '+966555100200')->firstOrFail();
        $category = FacilityCategory::firstOrCreate(['name' => 'مقاول تنفيذ'], ['is_active' => true, 'order' => 1]);

        $this->post('/register/facility', ['owner_name' => 'سارة', 'name' => 'شركة نماء', 'facility_category_id' => $category->id])
            ->assertRedirect(route('facility.dashboard'));
        $this->assertTrue($user->facilities()->where('name', 'شركة نماء')->exists());
    }

    public function test_known_number_signs_in_without_the_second_step(): void
    {
        $user = $this->makeUser('client', ['phone_number' => '+966555100200']);
        $this->login(['password' => 'password123'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_known_number_with_a_wrong_password_stays_on_the_page(): void
    {
        $user = $this->makeUser('client', ['phone_number' => '+966555100200']);
        $this->login()->assertSessionHasErrors('password')->assertSessionMissing('signup');
        $this->assertGuest();
        $this->assertTrue(Hash::check('password123', $user->fresh()->password));
    }

    public function test_new_number_needs_a_valid_phone_and_an_eight_character_password(): void
    {
        $this->login(['password' => '1'])->assertSessionHasErrors('password')->assertSessionMissing('signup');
        $this->login(['phone_number' => '0512'])->assertSessionHasErrors('phone_number')->assertSessionMissing('signup');
    }

    public function test_arabic_digits_are_the_same_number(): void
    {
        $this->login(['phone_number' => '٠٥٥٥١٠٠٢٠٠']);
        $this->chooseType('client');
        $this->assertTrue($this->exists());
    }

    public function test_the_number_can_be_changed_before_the_account_is_created(): void
    {
        $this->login();
        $this->post('/login/phone/change')->assertRedirect(route('phone.otp.login.form'))->assertSessionMissing('signup');
        $this->get('/login/phone')->assertSee('name="password"', false)->assertSee('0555100200');
        $this->chooseType('client')->assertSessionHas('notice');
        $this->assertFalse($this->exists());
    }

    public function test_the_second_step_expires_and_never_takes_over_a_number_registered_meanwhile(): void
    {
        $this->login();
        $this->travel(21)->minutes();
        $this->chooseType('client')->assertRedirect(route('phone.otp.login.form'));
        $this->assertFalse($this->exists());
        $this->travelBack();

        $this->login();
        $user = $this->makeUser('client', ['phone_number' => '+966555100200']);
        $this->chooseType('facility')->assertRedirect(route('phone.otp.login.form'));
        $this->assertGuest();
        $this->assertTrue(Hash::check('password123', $user->fresh()->password));
    }

    public function test_abandoned_company_sign_up_continues_at_the_next_login(): void
    {
        \App\Models\Role::firstOrCreate(['name' => 'facility'], ['display_name' => 'facility']);
        $this->login();
        $this->chooseType('facility');
        $this->post('/logout');
        $this->login()->assertRedirect(route('facility.onboarding.create'));
    }

    public function test_new_number_with_a_code_also_chooses_the_type_next(): void
    {
        $this->enableCodes();
        $this->post('/login/phone/otp', ['phone_number' => '0555100200']);
        $this->post('/login/phone/verify', ['otp' => '1234', 'password' => 'Secret-123', 'password_confirmation' => 'Secret-123'])
            ->assertRedirect(route('phone.otp.login.form'));
        $this->assertFalse($this->exists());
        $this->chooseType('client')->assertRedirect('/dashboard');
        $this->assertNotNull(User::where('phone_number', '+966555100200')->first()->phone_verified_at);
    }

    public function test_client_dashboard_offers_to_register_a_company(): void
    {
        $this->actingAs($this->makeUser('client'))->get(route('client.dashboard'))
            ->assertOk()->assertSee(route('facility.onboarding.create'), false);
    }

    public function test_forgot_password_without_codes_points_to_support(): void
    {
        config(['services.authentica.api_key' => null]);
        $this->get('/login/phone')->assertOk()->assertSee(route('password.forgot'), false);
        $this->get('/forgot-password')->assertOk()->assertSee(route('public.contact'), false)->assertDontSee('name="reset"', false);
    }

    public function test_forgot_password_with_a_code_sets_the_new_password(): void
    {
        $this->enableCodes();
        $user = $this->makeUser('client', ['phone_number' => '+966555100200']);

        $this->post('/login/phone/otp', ['phone_number' => '0555100200', 'reset' => 1])->assertRedirect(route('phone.otp.verify.form'));
        $this->post('/login/phone/verify', ['otp' => '1234'])->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->post('/login/phone/verify', ['otp' => '1234', 'password' => 'New-pass-1', 'password_confirmation' => 'New-pass-1'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('New-pass-1', $user->fresh()->password));
    }

    public function test_a_wrong_code_never_changes_the_password(): void
    {
        config(['services.authentica.api_key' => 'test-key', 'services.authentica.base_url' => 'https://otp.test']);
        Http::fake(['otp.test/api/v2/send-otp' => Http::response(['success' => true]), 'otp.test/api/v2/verify-otp' => Http::response(['verified' => false])]);
        $user = $this->makeUser('client', ['phone_number' => '+966555100200']);
        $this->post('/login/phone/otp', ['phone_number' => '0555100200', 'reset' => 1]);
        $this->post('/login/phone/verify', ['otp' => '1234', 'password' => 'New-pass-1', 'password_confirmation' => 'New-pass-1'])->assertSessionHasErrors('otp');
        $this->assertGuest();
        $this->assertTrue(Hash::check('password123', $user->fresh()->password));
    }

    public function test_plain_code_login_keeps_the_password(): void
    {
        $this->enableCodes();
        $user = $this->makeUser('client', ['phone_number' => '+966555100200']);
        $this->post('/login/phone/otp', ['phone_number' => '0555100200']);
        $this->post('/login/phone/verify', ['otp' => '1234', 'password' => 'Sneaky-99', 'password_confirmation' => 'Sneaky-99'])->assertRedirect();
        $this->assertTrue(Hash::check('password123', $user->fresh()->password));
    }

    public function test_reset_for_an_unknown_phone_sends_nothing(): void
    {
        $this->enableCodes();
        $this->post('/login/phone/otp', ['phone_number' => '0555100200', 'reset' => 1])
            ->assertRedirect(route('password.forgot'))->assertSessionHasErrors('phone_number');
        Http::assertNothingSent();
    }
}
