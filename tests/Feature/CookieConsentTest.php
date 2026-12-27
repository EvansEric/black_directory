<?php

use App\Models\Business;
use App\Models\User;
use App\Services\CookieConsent;
use Livewire\Livewire;

beforeEach(function () {
    $this->withCredentials();
});

function consentBusiness(): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Consent Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Houston, TX',
        'description' => 'A local shop.',
        'is_verified' => true,
        'subscription_tier' => 'pro',
        'subscription_status' => 'active',
        'website' => 'https://example.com',
        'youtube_videos' => ['https://www.youtube.com/watch?v=abcdefghijk'],
    ]);
}

it('does not record views, clicks or saves without analytics consent', function (?string $value) {
    $business = consentBusiness();
    if ($value !== null) {
        $this->withUnencryptedCookie(CookieConsent::COOKIE_NAME, $value);
    }

    $this->get(route('businesses.show', $business))->assertOk();
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'website_clicks'])->assertNoContent();
    Livewire::withCookie(CookieConsent::COOKIE_NAME, $value ?? '')
        ->actingAs(User::factory()->create())->test('business-list')->call('toggleSaved', $business->id);

    $this->assertDatabaseCount('business_analytics', 0);
    $this->assertDatabaseCount('business_favorites', 1);
})->with([
    'no choice' => [null],
    'rejected' => ['v1.0.0'],
    'media only' => ['v1.0.1'],
    'malformed' => ['v1.1.0.extra'],
]);

it('records analytics only after opt-in and stops after withdrawal', function () {
    $business = consentBusiness();

    $this->withUnencryptedCookie(CookieConsent::COOKIE_NAME, 'v1.1.0')
        ->get(route('businesses.show', $business))->assertOk();
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'website_clicks'])->assertNoContent();
    $this->assertDatabaseHas('business_analytics', [
        'business_id' => $business->id,
        'profile_views' => 1,
        'website_clicks' => 1,
    ]);

    $this->withUnencryptedCookie(CookieConsent::COOKIE_NAME, 'v1.0.0')
        ->postJson(route('businesses.engagement', $business), ['metric' => 'website_clicks'])->assertNoContent();
    $this->assertDatabaseHas('business_analytics', ['business_id' => $business->id, 'website_clicks' => 1]);
});

it('renders consent controls without loading tag manager or external videos in the initial document', function () {
    $business = consentBusiness();
    $html = $this->get(route('businesses.show', $business))
        ->assertOk()
        ->assertSee('Your cookie choices')
        ->assertSee('Reject optional')
        ->assertSee('Accept all')
        ->assertSee('Save choices')
        ->assertDontSee('<script async src="https://www.googletagmanager.com', false)
        ->getContent();

    expect($html)->toMatch('/<template x-if="\\$store\\.cookieConsent\\.media">\\s*<iframe\\s+src="https:\\/\\/www\\.youtube-nocookie\\.com\\/embed\\//');
});
