<?php

use App\Models\Business;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\BusinessSubscriptionManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('lets an authenticated user permanently delete their account and data', function () {
    config(['cashier.secret' => null]);
    Storage::fake('public');
    $image = UploadedFile::fake()->image('business.jpg');
    $imagePath = $image->store('businesses', 'public');
    $avatar = UploadedFile::fake()->image('avatar.jpg');
    $avatarPath = $avatar->store('avatars', 'public');

    $user = User::factory()->create(['avatar' => $avatarPath]);
    $business = Business::create([
        'user_id' => $user->id,
        'name' => 'Deleting Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'This shop will be deleted.',
        'image' => $imagePath,
    ]);
    $subscriptionId = DB::table('subscriptions')->insertGetId([
        'business_id' => $business->id,
        'type' => 'default',
        'stripe_id' => 'sub_account_deletion',
        'stripe_status' => 'canceled',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('subscription_items')->insert([
        'subscription_id' => $subscriptionId,
        'stripe_id' => 'si_account_deletion',
        'stripe_product' => 'prod_account_deletion',
        'stripe_price' => 'price_account_deletion',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Livewire::actingAs($user)
        ->test('pages::settings')
        ->call('deleteAccount')
        ->assertRedirect('/');

    expect(User::find($user->id))->toBeNull()
        ->and(Business::find($business->id))->toBeNull()
        ->and(DB::table('subscriptions')->where('id', $subscriptionId)->exists())->toBeFalse()
        ->and(DB::table('subscription_items')->where('subscription_id', $subscriptionId)->exists())->toBeFalse()
        ->and(auth()->check())->toBeFalse();
    Storage::disk('public')->assertMissing($imagePath);
    Storage::disk('public')->assertMissing($avatarPath);
});

it('does not allow an unauthenticated visitor to invoke account deletion', function () {
    $this->get(route('settings'))->assertRedirect(route('login'));
});

it('keeps the account and subscriptions when Stripe is unavailable', function () {
    config(['cashier.secret' => null]);
    $user = User::factory()->create();
    $business = Business::create([
        'user_id' => $user->id,
        'name' => 'Paid Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A paid listing.',
    ]);
    $business->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_account_blocked',
        'stripe_status' => 'active',
    ]);

    Livewire::actingAs($user)->test('pages::settings')
        ->call('deleteAccount')
        ->assertStatus(503);

    expect(User::find($user->id))->not->toBeNull()
        ->and(Business::find($business->id))->not->toBeNull()
        ->and($business->subscriptions()->exists())->toBeTrue();
});

it('keeps an account when its pending paid plan cannot be canceled', function () {
    config(['cashier.secret' => 'sk_test_configured']);
    $user = User::factory()->create();
    $user->forceFill(['pending_stripe_session_id' => 'cs_pending'])->save();
    $this->mock(BusinessSubscriptionManager::class)
        ->shouldReceive('cancelPendingPlan')
        ->once()
        ->andReturnFalse();

    Livewire::actingAs($user)->test('pages::settings')
        ->call('deleteAccount')
        ->assertStatus(502);

    expect(User::find($user->id))->not->toBeNull();
});

it('deletes account records through the account deletion service', function () {
    $user = User::factory()->create();
    Business::create([
        'user_id' => $user->id,
        'name' => 'Deleting Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'This shop will be deleted.',
    ]);

    app(AccountDeletionService::class)->delete($user);

    expect(User::find($user->id))->toBeNull()
        ->and(Business::where('user_id', $user->id)->exists())->toBeFalse();
});
