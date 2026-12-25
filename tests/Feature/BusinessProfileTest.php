<?php

use App\Models\Business;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('requires a regular signed-in user to view the business profile', function () {
    $this->get(route('profile'))->assertRedirect(route('login'));

    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get(route('profile'))->assertForbidden();
});

it('shows a regular user profile link above the current plan', function () {
    $user = User::factory()->create();

    $html = Livewire::actingAs($user)->test('navigation')->html();
    $profilePosition = strpos($html, route('profile'));
    $planPosition = strpos($html, 'data-current-plan');

    expect($profilePosition)->not->toBeFalse()
        ->and($planPosition)->not->toBeFalse()
        ->and($profilePosition)->toBeLessThan($planPosition);
});

it('shows settings directly below the regular user profile link', function () {
    $user = User::factory()->create();

    $html = Livewire::actingAs($user)->test('navigation')->html();
    $profilePosition = strpos($html, route('profile'));
    $settingsPosition = strpos($html, route('settings'));

    expect($profilePosition)->not->toBeFalse()
        ->and($settingsPosition)->toBeGreaterThan($profilePosition)
        ->and(substr($html, $profilePosition, $settingsPosition - $profilePosition))->not->toContain('data-current-plan');
});

it('does not show the profile link to admins but does show settings', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    Livewire::actingAs($admin)->test('navigation')
        ->assertDontSee(route('profile'), false)
        ->assertDontSee('Business Profile')
        ->assertSee(route('settings'), false);
});

it('lists owned businesses and provides add and edit controls', function () {
    $owner = User::factory()->create();
    $owned = Business::create([
        'user_id' => $owner->id,
        'name' => 'My Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A local shop.',
    ]);
    Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Another Owner Shop',
        'category' => 'Dining & Food',
        'location' => 'Atlanta, GA',
        'description' => 'Another shop.',
        'is_verified' => true,
    ]);

    $this->actingAs($owner)->get(route('profile'))
        ->assertOk()
        ->assertSee('Manage your businesses')
        ->assertSee('Add Business')
        ->assertSee('My Shop')
        ->assertSee('Edit Business')
        ->assertSee("edit-business', { businessId: {$owned->id} }", false)
        ->assertDontSee('Another Owner Shop')
        ->assertSee('Pending verification')
        ->assertSee('Free plan');
});

it('lets users upload and remove an avatar from settings', function () {
    Storage::fake('public');
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)
        ->test('pages::settings')
        ->assertSee('data-avatar-control', false)
        ->set('avatarUpload', UploadedFile::fake()->image('avatar.jpg'));

    $avatar = $user->fresh()->avatar;
    expect($avatar)->not->toBeNull();
    Storage::disk('public')->assertExists($avatar);
    $component->assertSeeHtml('src="'.Storage::disk('public')->url($avatar).'"');

    $component->call('removeAvatar');

    expect($user->fresh()->avatar)->toBeNull();
    Storage::disk('public')->assertMissing($avatar);
});

it('uses the public disk cloud URL for uploaded avatars in settings and navigation', function () {
    Storage::fake('public', ['url' => 'https://objects.example.test']);
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)
        ->test('pages::settings')
        ->set('avatarUpload', UploadedFile::fake()->image('avatar.jpg'));

    $avatar = $user->fresh()->avatar;
    expect($avatar)->not->toBeNull();
    Storage::disk('public')->assertExists($avatar);
    $component->assertSeeHtml('src="https://objects.example.test/'.$avatar.'"')
        ->assertDontSeeHtml('src="'.asset('storage/'.$avatar).'"');

    Livewire::test('navigation')
        ->assertSeeHtml('src="https://objects.example.test/'.$avatar.'"')
        ->assertDontSeeHtml('src="'.asset('storage/'.$avatar).'"');
});

it('allows admins to manage their account settings', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->get(route('settings'))
        ->assertOk()
        ->assertSee('Account settings')
        ->assertSee('Delete Account');
});
