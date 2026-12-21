<?php

use App\Models\User;
use App\Services\SafeRedirect;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

it('renders the password reset form from its named route', function () {
    $this->get(route('password.reset', ['token' => 'reset-token', 'email' => 'user@example.com']))
        ->assertOk()
        ->assertSee('reset-token')
        ->assertSee('user@example.com');
});

it('resets the password with a valid reset token', function () {
    $user = User::factory()->create(['email' => 'user@example.com']);
    $token = Password::createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ])->assertRedirect(route('home'));

    expect(Hash::check('NewPassword123!', $user->fresh()->password))->toBeTrue();
    expect($user->fresh()->auth_session_version)->toBe(1)
        ->and($user->fresh()->remember_token)->not->toBe($user->remember_token);
});

it('only accepts same-origin or root-relative authentication redirects', function () {
    config(['app.url' => 'https://directory.example']);
    $safeRedirect = app(SafeRedirect::class);

    expect($safeRedirect->internal('https://attacker.example/phish'))->toBe('/')
        ->and($safeRedirect->internal('//attacker.example/phish'))->toBe('/')
        ->and($safeRedirect->internal('https://directory.example/account?tab=security'))->toBe('/account?tab=security')
        ->and($safeRedirect->internal('/account'))->toBe('/account');
});

it('rate limits password update submissions by account and IP', function () {
    $payload = [
        'token' => 'invalid-token',
        'email' => 'user@example.com',
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ];

    foreach (range(1, 5) as $_) {
        $this->post(route('password.update'), $payload);
    }

    $this->post(route('password.update'), $payload)->assertTooManyRequests();
});
