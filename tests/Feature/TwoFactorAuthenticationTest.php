<?php

use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

function enableTwoFactorFor(User $user): string
{
    $google2fa = app(Google2FA::class);
    $secret = $google2fa->generateSecretKey();

    app(TwoFactorAuthentication::class)->enable($user, $secret, $google2fa->getCurrentOtp($secret));

    return $secret;
}

it('lets a user enable two factor authentication and displays recovery codes once', function () {
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)
        ->test('pages::settings')
        ->call('beginTwoFactor')
        ->assertSet('twoFactorSetup', true);

    $secret = $component->get('twoFactorSecret');
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    $component->set('twoFactorConfirmation', $code)
        ->call('confirmTwoFactor')
        ->assertHasNoErrors()
        ->assertSet('twoFactorSetup', false);

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull()
        ->and($user->fresh()->two_factor_secret)->toBe($secret)
        ->and($user->fresh()->two_factor_recovery_codes)->toHaveCount(8)
        ->and($component->get('twoFactorRecoveryCodes'))->toHaveCount(8);
});

it('lets a user cancel two factor setup without enabling it', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::settings')
        ->call('beginTwoFactor')
        ->call('cancelTwoFactor')
        ->assertSet('twoFactorSetup', false)
        ->assertSet('twoFactorSecret', '');

    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();
});

it('rate limits two-factor security setting actions per account and IP', function () {
    $user = User::factory()->create();
    $component = Livewire::actingAs($user)->test('pages::settings');

    foreach (range(1, 10) as $_) {
        $component->call('beginTwoFactor');
    }

    $component->call('beginTwoFactor')->assertDispatched('toastr');
});

it('requires a two factor challenge after a valid password login', function () {
    $user = User::factory()->create();
    enableTwoFactorFor($user);

    Livewire::test('auth-modal')
        ->set('loginEmail', $user->email)
        ->set('loginPassword', 'password')
        ->call('login')
        ->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();
    $this->assertEquals($user->id, session('two_factor.pending_user_id'));
});

it('completes a challenge with a valid authenticator code', function () {
    $user = User::factory()->create();
    $secret = enableTwoFactorFor($user);
    $this->withSession([
        'two_factor.pending_user_id' => $user->id,
        'two_factor.remember' => true,
        'two_factor.intended_url' => route('profile'),
    ]);

    Livewire::test('pages::two-factor-challenge')
        ->set('code', app(Google2FA::class)->getCurrentOtp($secret))
        ->call('verify')
        ->assertRedirect(route('profile'));

    $this->assertAuthenticatedAs($user);
    $this->assertSame($user->id, session('two_factor.verified_user_id'));
});

it('rejects external intended destinations after a two-factor challenge', function () {
    $user = User::factory()->create();
    $secret = enableTwoFactorFor($user);
    $this->withSession([
        'two_factor.pending_user_id' => $user->id,
        'two_factor.pending_session_version' => $user->auth_session_version,
        'two_factor.intended_url' => '//attacker.example/phish',
    ]);

    Livewire::test('pages::two-factor-challenge')
        ->set('code', app(Google2FA::class)->getCurrentOtp($secret))
        ->call('verify')
        ->assertRedirect('/');
});

it('rejects a two factor challenge started before account deactivation', function () {
    $user = User::factory()->create();
    $secret = enableTwoFactorFor($user);
    $user->forceFill(['auth_session_version' => 1])->save();
    $this->withSession([
        'two_factor.pending_user_id' => $user->id,
        'two_factor.pending_session_version' => 0,
    ]);

    Livewire::test('pages::two-factor-challenge')
        ->set('code', app(Google2FA::class)->getCurrentOtp($secret))
        ->call('verify')
        ->assertHasErrors('code');

    $this->assertGuest();
});

it('consumes recovery codes after one use', function () {
    $user = User::factory()->create();
    $secret = app(Google2FA::class)->generateSecretKey();
    $codes = app(TwoFactorAuthentication::class)->enable(
        $user,
        $secret,
        app(Google2FA::class)->getCurrentOtp($secret),
    );
    $recoveryCode = $codes[0];
    $this->withSession(['two_factor.pending_user_id' => $user->id]);

    Livewire::test('pages::two-factor-challenge')
        ->set('code', $recoveryCode)
        ->call('verify')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->two_factor_recovery_codes)->toHaveCount(7);
    expect(app(TwoFactorAuthentication::class)->verify($user->fresh(), $recoveryCode))->toBeFalse();
});

it('protects remembered sessions until a challenge is completed', function () {
    $user = User::factory()->create();
    enableTwoFactorFor($user);
    Auth::logout();
    session()->forget('two_factor.verified_user_id');
    $this->actingAs($user);

    $this->get(route('settings'))
        ->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();
    $this->assertSame($user->id, session('two_factor.pending_user_id'));
});

it('requires a valid code before disabling two factor authentication', function () {
    $user = User::factory()->create();
    $secret = enableTwoFactorFor($user);
    $this->withSession(['two_factor.verified_user_id' => $user->id]);

    Livewire::actingAs($user)
        ->test('pages::settings')
        ->set('twoFactorActionCode', '000000')
        ->call('disableTwoFactor')
        ->assertHasErrors('twoFactorActionCode');

    Livewire::actingAs($user->fresh())
        ->test('pages::settings')
        ->set('twoFactorActionCode', app(Google2FA::class)->getCurrentOtp($secret))
        ->call('disableTwoFactor')
        ->assertHasNoErrors();

    expect($user->fresh()->two_factor_confirmed_at)->toBeNull()
        ->and($user->fresh()->two_factor_secret)->toBeNull();
});
