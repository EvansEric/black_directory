<?php

use App\Models\Business;
use App\Models\User;
use App\Notifications\SavedSearchMatches;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function alertBusiness(array $attributes = []): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'New Coffee Shop',
        'category' => 'Dining & Food',
        'city' => 'Houston',
        'state' => 'TX',
        'description' => 'Local coffee.',
        'is_verified' => true,
        ...$attributes,
    ]);
}

it('sends opted-in alerts for newly public matches without repeating them', function () {
    $this->freezeTime();
    Notification::fake();
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('saved-searches.store'), [
        'name' => 'Coffee', 'search' => 'coffee', 'location' => 'Houston',
        'category' => 'Dining & Food', 'alerts_enabled' => 1,
    ])->assertRedirect();
    $this->travel(1)->days();
    alertBusiness();
    $pending = alertBusiness(['name' => 'Pending Coffee', 'is_verified' => false]);
    alertBusiness(['name' => 'Dallas Coffee', 'city' => 'Dallas']);
    $this->travel(1)->days();
    $pending->update(['is_verified' => true]);
    $this->travel(6)->days();

    $this->artisan('saved-searches:send-alerts')->assertSuccessful();
    Notification::assertSentTo($user, SavedSearchMatches::class, fn ($notification) => str_contains($notification->toMail($user)->introLines[0], '2 newly public'));
    $this->artisan('saved-searches:send-alerts')->assertSuccessful();
    Notification::assertSentToTimes($user, SavedSearchMatches::class, 1);
});

it('does not send disabled or unverified searches and protects other users searches', function () {
    $this->freezeTime();
    Notification::fake();
    $owner = User::factory()->unverified()->create();
    $search = $owner->savedSearches()->create([
        'name' => 'Local', 'alerts_enabled' => true, 'last_checked_at' => now(),
    ]);
    $other = User::factory()->create();
    $this->actingAs($other)->patch(route('saved-searches.alerts', $search), ['enabled' => 0])->assertNotFound();
    $this->get(route('saved-searches.show', $search))->assertNotFound();
    $this->delete(route('saved-searches.destroy', $search))->assertNotFound();
    $this->travel(1)->days();
    alertBusiness();
    $this->travel(8)->days();
    $this->artisan('saved-searches:send-alerts')->assertSuccessful();
    Notification::assertNothingSent();
    $owner->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($owner)->patch(route('saved-searches.alerts', $search), ['enabled' => 0])->assertRedirect();
    $this->artisan('saved-searches:send-alerts')->assertSuccessful();
    Notification::assertNothingSent();
});

it('detects a listing published in the same second as a saved search', function () {
    $this->travelTo(now()->startOfSecond()->setMicrosecond(100000));
    Notification::fake();
    $user = User::factory()->create();
    $search = $user->savedSearches()->create([
        'name' => 'Coffee', 'search' => 'coffee', 'alerts_enabled' => true, 'last_checked_at' => now(),
    ]);
    $this->travelTo(now()->addMicroseconds(100000));
    $business = alertBusiness();
    $this->actingAs($user)->get(route('saved-searches.show', $search))->assertSee($business->name);
    $this->travel(8)->days();
    $this->artisan('saved-searches:send-alerts')->assertSuccessful();
    Notification::assertSentTo($user, SavedSearchMatches::class);
});

it('records saves without browsing and shows only the last ninety days', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $business = alertBusiness();
    $this->actingAs($user)->get(route('businesses.show', $business))->assertOk();
    expect($user->activities()->count())->toBe(0);
    Livewire::actingAs($user)->test('business-list')->call('toggleSaved', $business->id);
    expect($user->activities()->firstOrFail()->action)->toBe('saved');
    $this->get(route('saved-collections.index'))->assertSee('Saved')->assertSee($business->name);
    $this->travel(91)->days();
    $this->get(route('saved-collections.index'))->assertSee('No recent activity.');
});
