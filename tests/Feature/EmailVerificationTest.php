<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('sends a verification email when a user registers', function () {
    Notification::fake();

    Livewire::test('auth-modal')
        ->set('registerName', 'New User')
        ->set('registerEmail', 'new@example.com')
        ->set('registerPassword', 'password123')
        ->set('registerPassword_confirmation', 'password123')
        ->call('register')
        ->assertRedirect(route('verification.notice'));

    $user = User::query()->where('email', 'new@example.com')->firstOrFail();

    $this->assertAuthenticatedAs($user);
    expect($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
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
