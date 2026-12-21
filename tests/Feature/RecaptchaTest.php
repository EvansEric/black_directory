<?php

use App\Models\User;
use App\Services\Recaptcha;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'app.url' => 'https://noirdirectory.example',
        'services.recaptcha.enabled' => true,
        'services.recaptcha.site_key' => 'site-key',
        'services.recaptcha.secret_key' => 'secret-key',
        'services.recaptcha.minimum_score' => 0.5,
        'services.recaptcha.verify_url' => 'https://recaptcha.test/siteverify',
    ]);
});

function googleRecaptchaResponse(array $overrides = []): array
{
    return [
        'success' => true,
        'score' => 0.9,
        'action' => 'auth_login',
        'hostname' => 'noirdirectory.example',
        ...$overrides,
    ];
}

it('verifies a valid reCAPTCHA v3 response', function () {
    Http::fake([
        'https://recaptcha.test/siteverify' => Http::response(googleRecaptchaResponse()),
    ]);

    $request = request()->duplicate([], [], [], [], [], [
        'REMOTE_ADDR' => '127.0.0.1',
    ]);

    app(Recaptcha::class)->verifyOrFail('valid-token', 'auth_login', $request);

    Http::assertSent(fn ($request): bool => $request['secret'] === 'secret-key'
        && $request['response'] === 'valid-token');
});

it('rejects low scores, mismatched actions, and incorrect hostnames', function (
    array $response,
) {
    Http::fake([
        'https://recaptcha.test/siteverify' => Http::response($response),
    ]);

    expect(fn () => app(Recaptcha::class)->verifyOrFail('token', 'auth_login', request()))
        ->toThrow(ValidationException::class);
})->with([
    'low score' => [['score' => 0.2]],
    'wrong action' => [['action' => 'auth_register']],
    'wrong hostname' => [['hostname' => 'attacker.example']],
    'failed verification' => [['success' => false]],
]);

it('does not require tokens when reCAPTCHA credentials are not configured', function () {
    config([
        'services.recaptcha.enabled' => false,
        'services.recaptcha.site_key' => null,
        'services.recaptcha.secret_key' => null,
    ]);

    Http::preventStrayRequests();

    app(Recaptcha::class)->verifyOrFail('', 'auth_login', request());

    Http::assertNothingSent();
});

it('fails explicitly in production when reCAPTCHA is enabled without credentials', function () {
    $previousEnvironment = app()->environment();
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'services.recaptcha.enabled' => true,
        'services.recaptcha.site_key' => null,
        'services.recaptcha.secret_key' => null,
    ]);

    try {
        expect(fn () => app(Recaptcha::class)->enabled())->toThrow(LogicException::class);
    } finally {
        app()->detectEnvironment(fn (): string => $previousEnvironment);
    }
});

it('rate limits login, registration, and password reset attempts by account and IP', function () {
    $component = Livewire::test('auth-modal')
        ->set('loginEmail', 'target@example.com')
        ->set('loginPassword', 'incorrect-password');

    foreach (range(1, 5) as $_) {
        $component->call('login');
    }

    $component->call('login')->assertHasErrors(['loginEmail']);

    $registration = Livewire::test('auth-modal')
        ->set('registerName', 'New User')
        ->set('registerEmail', 'new@example.com')
        ->set('registerPassword', 'short')
        ->set('registerPassword_confirmation', 'short');

    foreach (range(1, 5) as $_) {
        $registration->call('register');
    }

    $registration->call('register')->assertHasErrors(['registerEmail']);

    $reset = Livewire::test('auth-modal')->set('forgotEmail', 'target@example.com');

    foreach (range(1, 3) as $_) {
        $reset->call('requestPasswordReset');
    }

    $reset->call('requestPasswordReset')->assertHasErrors(['forgotEmail']);
});

it('requires a Livewire submission to satisfy configured reCAPTCHA', function () {
    Http::fake([
        'https://recaptcha.test/siteverify' => Http::response(googleRecaptchaResponse()),
    ]);

    Livewire::test('auth-modal')
        ->set('registerName', 'Jordan Ellis')
        ->set('registerEmail', 'jordan@example.com')
        ->set('registerPassword', 'password123')
        ->set('registerPassword_confirmation', 'password123')
        ->call('register', '')
        ->assertHasErrors(['recaptcha']);
});

it('passes a valid token through the Livewire login action', function () {
    $user = User::factory()->create();
    Http::fake([
        'https://recaptcha.test/siteverify' => Http::response(googleRecaptchaResponse()),
    ]);

    Livewire::test('auth-modal')
        ->set('loginEmail', $user->email)
        ->set('loginPassword', 'password')
        ->call('login', 'valid-token')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($user);
});

it('loads the v3 client only when configured', function () {
    $this->get(route('home'))
        ->assertSee('recaptcha/api.js?render=site-key', false)
        ->assertSee('window.noirRecaptchaSiteKey', false);
});
