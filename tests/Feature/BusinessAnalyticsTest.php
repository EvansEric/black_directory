<?php

use App\Models\Business;
use App\Models\User;
use App\Services\BusinessAnalytics;
use App\Services\CookieConsent;
use App\Services\SubscriptionGating;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->withCredentials()->withUnencryptedCookie(CookieConsent::COOKIE_NAME, 'v1.1.0');
    Livewire::withCookie(CookieConsent::COOKIE_NAME, 'v1.1.0');
});

function analyticsBusiness(array $attributes = [], ?User $owner = null): Business
{
    return Business::create([
        'user_id' => ($owner ?? User::factory()->create())->id,
        'name' => 'Analytics Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'An analytics-enabled business.',
        'is_verified' => true,
        'subscription_tier' => 'pro',
        'subscription_status' => 'active',
        'website' => 'https://example.com',
        'phone' => '555-123-4567',
        ...$attributes,
    ]);
}

it('counts one profile view per business per session per day across public surfaces', function () {
    $this->travelTo(now()->startOfDay()->addHours(12));
    $business = analyticsBusiness(['custom_slug' => 'analytics-shop']);

    $this->get(route('businesses.show', $business))->assertOk();
    $this->get(route('businesses.show', $business))->assertOk();
    $this->get(route('business.link', $business->custom_slug))->assertOk();
    $this->get(route('businesses.card', $business))->assertOk();
    Livewire::test('business-details-modal')->call('open', $business->id);

    $this->assertDatabaseHas('business_analytics', [
        'business_id' => $business->id, 'date' => now()->toDateString(), 'profile_views' => 1,
    ]);
    $this->assertDatabaseCount('business_analytics', 1);

    $this->travel(1)->days();
    $this->get(route('businesses.show', $business))->assertOk();
    $this->assertDatabaseHas('business_analytics', [
        'business_id' => $business->id, 'date' => now()->toDateString(), 'profile_views' => 1,
    ]);
    $this->assertDatabaseCount('business_analytics', 2);
});

it('does not count the legacy numeric profile redirect as another view', function () {
    $business = analyticsBusiness();
    $this->get('/businesses/'.$business->id)->assertStatus(301);
    $this->assertDatabaseCount('business_analytics', 0);

    $this->get(route('businesses.show', $business))->assertOk();
    $this->assertDatabaseHas('business_analytics', ['business_id' => $business->id, 'profile_views' => 1]);
});

it('excludes owner and admin activity from all metrics', function (string $viewer) {
    $business = analyticsBusiness();
    $user = $viewer === 'owner' ? $business->user : User::factory()->create(['is_admin' => true]);
    $this->actingAs($user)->get(route('businesses.show', $business))->assertOk();
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'website_clicks'])->assertNoContent();
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'call_clicks'])->assertNoContent();
    Livewire::actingAs($user)->test('business-list')->call('toggleSaved', $business->id);

    $this->assertDatabaseCount('business_analytics', 0);
})->with(['owner', 'admin']);

it('excludes identified bots, prefetches, and head requests', function () {
    $business = analyticsBusiness();
    $url = route('businesses.show', $business);
    $this->withHeader('User-Agent', 'Googlebot')->get($url)->assertOk();
    $this->withHeader('User-Agent', 'Browser')->withHeader('Sec-Purpose', 'prefetch')->get($url)->assertOk();
    $this->flushHeaders();
    $this->head($url)->assertOk();

    $this->assertDatabaseCount('business_analytics', 0);
});

it('increments click totals and records attached saves but not unsaves', function () {
    $business = analyticsBusiness();
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'website_clicks'])->assertNoContent();
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'website_clicks'])->assertNoContent();
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'call_clicks'])->assertNoContent();

    $customer = User::factory()->create();
    $component = Livewire::actingAs($customer)->test('business-list')->call('toggleSaved', $business->id);
    $this->assertDatabaseHas('business_analytics', [
        'business_id' => $business->id,
        'profile_views' => 0, 'website_clicks' => 2, 'call_clicks' => 1, 'saves' => 1,
    ]);
    $component->call('toggleSaved', $business->id);
    $this->assertDatabaseHas('business_analytics', ['business_id' => $business->id, 'saves' => 1]);
    $this->assertDatabaseCount('business_favorites', 0);
});

it('rejects spoofed save and view events and unavailable contact actions', function () {
    $business = analyticsBusiness(['phone' => null, 'website' => null]);
    $url = route('businesses.engagement', $business);
    foreach (['saves', 'profile_views', 'unknown'] as $metric) {
        $this->postJson($url, ['metric' => $metric])->assertUnprocessable()->assertJsonValidationErrors('metric');
    }
    $this->postJson($url, ['metric' => 'website_clicks'])->assertUnprocessable();
    $this->postJson($url, ['metric' => 'call_clicks'])->assertUnprocessable();
    $business->update(['is_verified' => false]);
    $this->postJson($url, ['metric' => 'call_clicks'])->assertNotFound();
    $this->assertDatabaseCount('business_analytics', 0);
});

it('returns an explicit error when click tracking storage is unavailable', function () {
    $business = analyticsBusiness();
    $this->mock(BusinessAnalytics::class)
        ->shouldReceive('record')->once()->andReturn(false);

    $this->postJson(route('businesses.engagement', $business), ['metric' => 'website_clicks'])
        ->assertStatus(503)
        ->assertJsonPath('message', 'Engagement tracking is temporarily unavailable.');
});

it('only exposes analytics to the eligible listing owner', function () {
    $business = analyticsBusiness();
    $url = route('businesses.analytics', $business);
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs($business->user)->get($url)->assertOk()
        ->assertSee('Pro Analytics')
        ->assertSee('Your analytics start here')
        ->assertSee('noindex, follow')
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertHeaderContains('Cache-Control', 'private');
    $this->get(route('profile'))->assertSee(route('businesses.analytics', $business));

    $business->update(['subscription_status' => 'canceled', 'subscription_ends_at' => now()->subDay()]);
    $this->get($url)->assertForbidden();
    $this->get(route('profile'))->assertDontSee(route('businesses.analytics', $business));
});

it('grants analytics for complimentary and shared Pro plans but not standard or unverified listings', function () {
    $owner = User::factory()->create();
    $primary = analyticsBusiness([], $owner);
    $second = analyticsBusiness(['name' => 'Second Shop', 'subscription_tier' => 'free'], $owner);
    expect(SubscriptionGating::canAccessAnalytics($second))->toBeTrue();
    $this->actingAs($owner)->get(route('businesses.analytics', $second))->assertOk();

    $primary->update(['subscription_tier' => 'standard']);
    $this->get(route('businesses.analytics', $second))->assertForbidden();
    $owner->forceFill(['complimentary_plan_tier' => 'pro'])->save();
    $this->get(route('businesses.analytics', $second))->assertOk();

    $second->update(['is_verified' => false]);
    $this->get(route('businesses.analytics', $second))->assertForbidden();
});

it('reports exactly the last thirty calendar days for the requested business', function () {
    $this->travelTo(now()->startOfDay()->addHours(12));
    $business = analyticsBusiness();
    $other = analyticsBusiness(['name' => 'Other Shop']);
    foreach ([-30 => 100, -29 => 2, 0 => 3, 1 => 200] as $days => $count) {
        DB::table('business_analytics')->insert([
            'business_id' => $business->id,
            'date' => now()->addDays($days)->toDateString(),
            'profile_views' => $count,
            'website_clicks' => $count * 2,
            'call_clicks' => $count * 3,
            'saves' => $count * 4,
        ]);
    }
    DB::table('business_analytics')->insert([
        'business_id' => $other->id, 'date' => now()->toDateString(), 'profile_views' => 999,
    ]);

    $this->actingAs($business->user)->get(route('businesses.analytics', $business))
        ->assertOk()->assertViewHas('totals', [
            'profile_views' => 5, 'website_clicks' => 10, 'call_clicks' => 15, 'saves' => 20,
        ]);
});

it('collects consented engagement without Pro access and preserves historical totals on expiry', function () {
    $business = analyticsBusiness(['subscription_tier' => 'standard']);
    $this->get(route('businesses.show', $business))->assertOk();
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'website_clicks'])->assertNoContent();
    $this->assertDatabaseHas('business_analytics', ['business_id' => $business->id, 'profile_views' => 1, 'website_clicks' => 1]);

    $business->update(['subscription_tier' => 'pro']);
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'website_clicks'])->assertNoContent();
    $business->update(['subscription_status' => 'canceled', 'subscription_ends_at' => now()->subDay()]);
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'website_clicks'])->assertUnprocessable();
    $this->assertDatabaseHas('business_analytics', ['business_id' => $business->id, 'website_clicks' => 2]);

    $business->delete();
    $this->assertDatabaseCount('business_analytics', 0);
});

it('shows owners a real free-plan preview without exposing pro analytics', function () {
    $business = analyticsBusiness(['subscription_tier' => 'free']);
    $this->get(route('businesses.show', $business))->assertOk();
    $this->actingAs($business->user)->get(route('profile'))
        ->assertOk()
        ->assertSee('Analytics preview: 1 profile views in the last 30 days')
        ->assertSee('Only visitors who allow analytics are counted')
        ->assertSee('Explore Pro analytics');
    $this->get(route('businesses.analytics', $business))->assertForbidden();
});

it('tracks redirected website visits for secondary listings on a Pro owners account', function () {
    $primary = analyticsBusiness();
    $second = analyticsBusiness(['name' => 'Secondary', 'subscription_tier' => 'standard', 'custom_slug' => 'secondary'], $primary->user);
    $this->get(route('business.link', 'secondary'))->assertRedirect($second->website);
    $this->assertDatabaseHas('business_analytics', ['business_id' => $second->id, 'website_clicks' => 1]);
});
