<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('sends a verification email when a user registers', function () {
    Notification::fake();
    Http::fake([
        'api.pwnedpasswords.com/range/*' => Http::response(''),
    ]);

    Livewire::test('auth-modal')
        ->set('registerName', 'New User')
        ->set('registerEmail', 'new@example.com')
        ->set('registerPassword', 'Aa1!bcde')
        ->set('registerPassword_confirmation', 'Aa1!bcde')
        ->call('register')
        ->assertRedirect(route('verification.notice'));

    $user = User::query()->where('email', 'new@example.com')->firstOrFail();

    $this->assertAuthenticatedAs($user);
    expect($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rejects registration passwords that do not meet the stronger requirements', function () {
    Livewire::test('auth-modal')
        ->set('registerName', 'New User')
        ->set('registerEmail', 'new@example.com')
        ->set('registerPassword', 'Aa1!bc')
        ->set('registerPassword_confirmation', 'Aa1!bc')
        ->call('register')
        ->assertHasErrors(['registerPassword']);

    $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
});

it('rejects registration passwords found in known data breaches', function () {
    $password = 'StrongPassword123!';
    $hash = strtoupper(sha1($password));

    Http::fake([
        'api.pwnedpasswords.com/range/*' => Http::response(substr($hash, 5).":1\n"),
    ]);

    Livewire::test('auth-modal')
        ->set('registerName', 'New User')
        ->set('registerEmail', 'new@example.com')
        ->set('registerPassword', $password)
        ->set('registerPassword_confirmation', $password)
        ->call('register')
        ->assertHasErrors(['registerPassword']);

    $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
});

it('allows an authenticated user to verify their email with a signed link', function () {
    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
    );

    $this->actingAs($user)->get($url)
        ->assertRedirect(route('home'))
        ->assertSessionHas('status', 'Your email address has been verified.');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('resends a verification email for an unverified user', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->post(route('verification.send'))
        ->assertRedirect()
        ->assertSessionHas('status', 'If your email is not verified, a verification link has been sent.');

    Notification::assertSentTo($user, VerifyEmail::class);
});
