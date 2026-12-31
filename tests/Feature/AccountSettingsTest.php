<?php

use App\Jobs\DeliverWorkflowNotifications;
use App\Models\Business;
use App\Models\User;
use App\Notifications\BusinessStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function accountSettingsBusiness(User $owner): Business
{
    return Business::create([
        'user_id' => $owner->id,
        'name' => 'Settings Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A business for account settings tests.',
    ]);
}

it('allows a user to update their name without re-entering their password', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::settings')
        ->set('name', 'Updated User')
        ->call('updateAccount')
        ->assertHasNoErrors();

    expect($user->fresh()->name)->toBe('Updated User');
});

it('keeps the account email fixed while allowing the name to be updated', function () {
    $user = User::factory()->create();
    $verifiedAt = $user->email_verified_at;

    Livewire::actingAs($user)
        ->test('pages::settings')
        ->assertSee('Email addresses are fixed and cannot be changed from settings.')
        ->assertSeeHtml('<div id="account-email"')
        ->assertDontSeeHtml('<input id="account-email"')
        ->assertDontSeeHtml('wire:model="email"')
        ->set('name', 'Updated User')
        ->call('updateAccount')
        ->assertHasNoErrors();

    expect($user->fresh()->email)->toBe($user->email)
        ->and($user->fresh()->email_verified_at->toDateTimeString())->toBe($verifiedAt->toDateTimeString())
        ->and($user->fresh()->name)->toBe('Updated User');
});

it('requires the current password to change a password and refreshes the active session version', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::settings')
        ->set('newPassword', 'new-password-123')
        ->set('newPasswordConfirmation', 'new-password-123')
        ->set('currentPassword', 'password')
        ->call('updateAccount')
        ->assertHasNoErrors();

    expect($user->fresh()->auth_session_version)->toBe(1)
        ->and(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();
});

it('saves email preferences and invalidates other sessions after password confirmation', function () {
    $user = User::factory()->create();
    Livewire::actingAs($user)->test('pages::settings')
        ->set('businessStatusEmailEnabled', false)
        ->call('saveEmailPreferences')
        ->assertHasNoErrors()
        ->set('sessionConfirmationPassword', 'password')
        ->call('logoutOtherSessions')
        ->assertHasNoErrors();

    expect($user->fresh()->business_status_email_enabled)->toBeFalse()
        ->and($user->fresh()->auth_session_version)->toBe(1);
});

it('allows a user to turn off business status emails', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test('pages::settings')
        ->call('setBusinessStatusEmailEnabled', false)
        ->call('saveEmailPreferences')
        ->assertHasNoErrors();

    expect($user->fresh()->business_status_email_enabled)->toBeFalse();
});

it('downloads a privacy export containing account and business data', function () {
    $user = User::factory()->create();
    accountSettingsBusiness($user);

    $response = $this->actingAs($user)->get(route('settings.export'));
    $response->assertOk()->assertDownload('noir-directory-account-data.json');

    $data = json_decode($response->streamedContent(), true, flags: JSON_THROW_ON_ERROR);

    expect($data['account']['email'])->toBe($user->email)
        ->and($data['businesses'][0]['name'])->toBe('Settings Shop');
});

it('emails an owner when their business verification status changes', function () {
    Notification::fake();
    $user = User::factory()->create();
    $business = accountSettingsBusiness($user);
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->patch(route('admin.businesses.verification', $business), ['is_verified' => true])
        ->assertRedirect();

    (new DeliverWorkflowNotifications)->handle();
    Notification::assertSentTo($user, BusinessStatusChanged::class);
});

it('respects the business status email preference', function () {
    Notification::fake();
    $user = User::factory()->create(['business_status_email_enabled' => false]);
    $business = accountSettingsBusiness($user);
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->patch(route('admin.businesses.verification', $business), ['is_verified' => true])
        ->assertRedirect();

    (new DeliverWorkflowNotifications)->handle();
    Notification::assertNothingSent();
});
