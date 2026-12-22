<?php

use App\Models\Business;
use App\Models\BusinessClaim;
use App\Models\BusinessReview;
use App\Models\ReviewVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function directoryBusiness(array $attributes = []): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Local Shop',
        'category' => 'Dining & Food',
        'city' => 'Houston',
        'state' => 'TX',
        'address' => '123 Main St',
        'zip' => '77001',
        'description' => 'A local business.',
        'is_verified' => true,
        ...$attributes,
    ]);
}

it('uses the public default for missing directory images without replacing uploaded images', function () {
    config(['filesystems.business_image_disk' => 'business-images']);
    Storage::fake('business-images', ['url' => 'https://images.example.test']);
    Storage::disk('business-images')->put('businesses/uploaded.jpg', 'existing image');
    directoryBusiness(['name' => 'No Image']);
    directoryBusiness(['name' => 'Uploaded Image', 'image' => 'businesses/uploaded.jpg']);
    directoryBusiness(['name' => 'Missing Image', 'image' => 'businesses/missing.jpg']);

    $component = Livewire::test('business-list')
        ->assertSeeHtml('src="'.asset('images/default_image_for_businesses.jpeg').'"')
        ->assertSeeHtml('src="https://images.example.test/businesses/uploaded.jpg"')
        ->assertDontSee('https://images.example.test/businesses/missing.jpg', false)
        ->assertSeeHtml('data-fallback="'.asset('images/default_image_for_businesses.jpeg').'"')
        ->assertSeeHtml('onerror="if (this.src !== this.dataset.fallback) this.src = this.dataset.fallback"');

    Storage::disk('business-images')->put('businesses/missing.jpg', 'restored image');
    $component->call('$refresh')->assertSeeHtml('src="https://images.example.test/businesses/missing.jpg"');
});

it('creates stable distinct slugs and redirects legacy numeric profile URLs', function () {
    $first = directoryBusiness(['city' => 'Sugarland']);
    $second = directoryBusiness();
    $numeric = directoryBusiness(['name' => '123']);

    expect($first->slug)->toBe('local-shop')
        ->and($second->slug)->toBe('local-shop-2')
        ->and($numeric->slug)->toBe('business-123')
        ->and($first->location)->toBe('Sugar Land, TX');
    $first->update(['name' => 'Renamed Shop']);
    expect($first->fresh()->slug)->toBe('local-shop');
    $this->get('/businesses/'.$first->id)->assertRedirect(route('businesses.show', $first))->assertStatus(301);
    $this->get(route('businesses.show', $first))->assertOk();
});

it('backfills unique slugs and normalizes existing city data', function () {
    $migration = require database_path('migrations/2026_12_12_000001_add_directory_features.php');
    $migration->down();
    $owner = User::factory()->create();
    foreach (['Same Shop', 'Same Shop', '123'] as $name) {
        DB::table('businesses')->insert([
            'user_id' => $owner->id, 'name' => $name, 'category' => 'Retail & Fashion',
            'city' => 'Sugarland', 'state' => 'TX', 'location' => 'Sugarland, TX', 'description' => 'Local business.',
        ]);
    }
    $migration->up();
    $rows = DB::table('businesses')->orderBy('id')->get();
    expect($rows->pluck('slug')->all())->toBe(['same-shop', 'same-shop-2', 'business-123'])
        ->and($rows->pluck('city')->all())->toBe(['Sugar Land', 'Sugar Land', 'Sugar Land'])
        ->and($rows->pluck('location')->all())->toBe(['Sugar Land, TX', 'Sugar Land, TX', 'Sugar Land, TX']);
});

it('hides small counts and empty ratings but displays a real rating', function () {
    $business = directoryBusiness(['reviews_count' => 99]);
    Livewire::test('business-list')->assertSee('Explore Verified Local Businesses')->assertDontSee('Not yet rated')->assertDontSee('5.0 (99)');
    $this->get(route('businesses.show', $business))->assertDontSee('Not yet rated');
    $customer = User::factory()->create();
    $verification = ReviewVerification::create(['business_id' => $business->id, 'user_id' => $customer->id, 'status' => 'consumed']);
    BusinessReview::create(['business_id' => $business->id, 'user_id' => $customer->id, 'review_verification_id' => $verification->id, 'rating' => 4]);
    Livewire::test('business-list')->assertSee('4.0 (1)');

    foreach (range(2, 24) as $index) {
        directoryBusiness(['user_id' => $business->user_id, 'name' => "Shop $index"]);
    }
    Livewire::test('business-list')->assertSee('Explore Verified Local Businesses')->assertDontSee('Showing 6 of 24');
    directoryBusiness(['user_id' => $business->user_id, 'name' => 'Shop 25']);
    Livewire::test('business-list')->assertSee('Showing 6 of 25 businesses')->assertDontSee('Explore Verified Local Businesses');
});

it('shows unclaimed listings without verified badges and only transfers after administrator approval', function () {
    $seed = directoryBusiness(['is_claimed' => false, 'is_verified' => true]);
    $claimant = User::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    expect($seed->fresh()->is_verified)->toBeFalse();
    Livewire::test('business-list')->assertSee($seed->name)->assertDontSee('Verified Black-Owned');
    $this->get(route('businesses.show', $seed))->assertOk()->assertSee('Own this business?')->assertSee(route('businesses.claim.create', $seed));
    $this->actingAs($claimant)->post(route('businesses.claim.store', $seed), ['message' => 'I own and operate this local business.'])->assertRedirect();
    $claim = BusinessClaim::query()->firstOrFail();
    expect($seed->fresh()->user_id)->not->toBe($claimant->id);
    $this->patch(route('admin.business-claims.update', $claim), ['decision' => 'approve'])->assertForbidden();
    $this->actingAs($admin)->patch(route('admin.business-claims.update', $claim), ['decision' => 'approve'])->assertRedirect();
    expect($seed->fresh()->user_id)->toBe($claimant->id)
        ->and($seed->fresh()->is_claimed)->toBeTrue()
        ->and($seed->fresh()->is_verified)->toBeTrue()
        ->and($claim->fresh()->status)->toBe('approved');
    $this->get(route('businesses.claim.create', $seed))->assertNotFound();
});

it('uses the public profile and direct website for unclaimed admin-seeded listings', function () {
    $seed = directoryBusiness([
        'user_id' => User::factory()->create(['is_admin' => true])->id,
        'is_claimed' => false,
        'custom_slug' => 'seeded-custom-link',
        'website' => 'https://example.test',
    ]);
    $this->get(route('businesses.show', $seed))->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('businesses.show', $seed).'">', false)
        ->assertSee('href="https://example.test"', false);
    $this->get(route('sitemap.businesses', 1))->assertSee(route('businesses.show', $seed))->assertDontSee(route('business.link', $seed->custom_slug));
});

it('offers share links for public listings but not pending private listings', function () {
    $owner = User::factory()->create();
    $verified = directoryBusiness(['name' => 'Verified Shop']);
    $unclaimed = directoryBusiness(['name' => 'Unclaimed Shop', 'is_claimed' => false]);
    $pending = directoryBusiness(['user_id' => $owner->id, 'name' => 'Pending Shop', 'is_verified' => false]);

    Livewire::actingAs($owner)->test('business-list')
        ->assertSeeHtml('data-share-url="'.route('businesses.show', $verified).'"')
        ->assertSeeHtml('data-share-url="'.route('businesses.show', $unclaimed).'"')
        ->assertSeeHtml('https://www.facebook.com/sharer/sharer.php?u='.rawurlencode(route('businesses.show', $verified)))
        ->assertSee('Share to apps')
        ->assertSee('Copy link')
        ->assertSee($pending->name)
        ->assertDontSeeHtml('data-share-url="'.route('businesses.show', $pending).'"');
});

it('keeps claim transfers within listing limits', function () {
    $claimant = User::factory()->create();
    directoryBusiness(['user_id' => $claimant->id]);
    $seed = directoryBusiness(['is_claimed' => false]);
    $claim = BusinessClaim::create(['business_id' => $seed->id, 'user_id' => $claimant->id, 'message' => 'I own this business.', 'status' => 'pending']);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->patch(route('admin.business-claims.update', $claim), ['decision' => 'approve'])
        ->assertSessionHasErrors('decision');
    expect($seed->fresh()->is_claimed)->toBeFalse()->and($claim->fresh()->status)->toBe('pending');
});

it('filters perks and videos together and displays their badges', function () {
    $both = directoryBusiness(['name' => 'Both Offers', 'perk_title' => '10% off', 'subscription_tier' => 'standard', 'youtube_videos' => ['https://youtu.be/dQw4w9WgXcQ']]);
    directoryBusiness(['name' => 'Perk Only', 'perk_title' => 'Free tea', 'subscription_tier' => 'standard']);
    directoryBusiness(['name' => 'Video Only', 'youtube_videos' => ['https://youtu.be/dQw4w9WgXcQ']]);
    Livewire::test('business-list')->set('hasPerk', true)->set('hasVideo', true)
        ->assertSee($both->name)->assertSee('Member Perk')->assertSee('Video Spotlight')
        ->assertDontSee('Perk Only')->assertDontSee('Video Only');
    $this->get(route('businesses.show', $both))->assertSee('10% off');
});

it('allows paid owners to edit perks but does not let free owners set them', function () {
    $paid = directoryBusiness(['subscription_tier' => 'standard', 'subscription_status' => 'active']);
    Livewire::actingAs($paid->user)->test('add-business-modal')
        ->call('editBusiness', $paid->id)
        ->set('perkTitle', '10% off')
        ->set('perkDescription', 'Mention Noir Directory.')
        ->call('save')->assertHasNoErrors();
    expect($paid->fresh()->perk_title)->toBe('10% off');

    $free = directoryBusiness();
    Livewire::actingAs($free->user)->test('add-business-modal')
        ->call('editBusiness', $free->id)
        ->set('perkTitle', 'Not allowed')
        ->call('save')->assertHasNoErrors();
    expect($free->fresh()->perk_title)->toBeNull();
});

it('matches perk filters and display to active plan entitlements', function () {
    $standard = directoryBusiness(['perk_title' => 'Standard perk', 'subscription_tier' => 'standard']);
    $expired = directoryBusiness(['perk_title' => 'Expired perk', 'subscription_tier' => 'standard', 'subscription_status' => 'canceled', 'subscription_ends_at' => now()->subDay()]);
    $grace = directoryBusiness(['perk_title' => 'Grace perk', 'subscription_tier' => 'standard', 'subscription_status' => 'canceled', 'subscription_ends_at' => now()->addDay()]);
    $complimentary = directoryBusiness(['user_id' => User::factory()->create(['complimentary_plan_tier' => 'standard'])->id, 'perk_title' => 'Complimentary perk']);
    $proOwner = User::factory()->create();
    directoryBusiness(['user_id' => $proOwner->id, 'subscription_tier' => 'pro']);
    $sharedPro = directoryBusiness(['user_id' => $proOwner->id, 'perk_title' => 'Shared Pro perk']);
    $admin = directoryBusiness(['user_id' => User::factory()->create(['is_admin' => true])->id, 'perk_title' => 'Admin perk', 'is_claimed' => false]);
    $pending = directoryBusiness(['perk_title' => 'Pending perk', 'subscription_tier' => 'standard', 'is_verified' => false]);
    $listings = collect([$standard, $expired, $grace, $complimentary, $sharedPro, $admin, $pending]);
    $eligible = Business::query()->withAvailablePerk()->pluck('id')->all();
    foreach ($listings as $business) {
        expect(in_array($business->id, $eligible, true))->toBe($business->fresh()->hasAvailablePerk());
    }
    expect($eligible)->toContain($standard->id, $grace->id, $complimentary->id, $sharedPro->id, $admin->id)
        ->not->toContain($expired->id, $pending->id);
    $this->get(route('businesses.show', $expired))->assertDontSee('Expired perk');
    Livewire::test('business-list')->set('hasPerk', true)->assertDontSee('Expired perk');
});

it('creates administrator listings as unclaimed', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    Livewire::actingAs($admin)->test('add-business-modal')
        ->set('name', 'Seeded Shop')
        ->set('description', 'A seeded local business.')
        ->call('setAddressFromAutocomplete', '123 Main St', 'Houston', 'TX', '77001', 29.76, -95.36)
        ->call('save')->assertHasNoErrors();
    $seed = Business::query()->where('name', 'Seeded Shop')->firstOrFail();
    expect($seed->is_claimed)->toBeFalse()->and($seed->is_verified)->toBeFalse();
    $this->actingAs($admin)->patch(route('admin.businesses.verification', $seed), ['is_verified' => true])->assertStatus(422);
});

it('serves indexed curated collections with matching businesses', function () {
    $brunch = directoryBusiness(['name' => 'Houston Brunch', 'tags' => ['brunch']]);
    directoryBusiness(['name' => 'Atlanta Brunch', 'city' => 'Atlanta', 'tags' => ['brunch']]);
    $this->get(route('collections.show', 'houston-black-owned-brunch'))->assertOk()
        ->assertSee('Black-Owned Brunch in Houston')->assertSee($brunch->name)->assertDontSee('Atlanta Brunch')
        ->assertSee('content="index, follow, max-image-preview:large"', false)
        ->assertSee('Discover local Black-owned brunch spots in Houston');
    $this->get(route('collections.show', 'missing'))->assertNotFound();
    $this->get(route('sitemap.pages'))->assertSee(route('collections.show', 'houston-black-owned-brunch'));
});

it('provides an owner sharing kit and downloadable QR only for approved listings', function () {
    $business = directoryBusiness();
    $this->actingAs($business->user)->get(route('profile'))->assertOk()
        ->assertSee('Copy Profile Link')->assertSee('Verified on Noir Directory')->assertSee(route('businesses.show', $business));
    $this->get(route('businesses.promo-qr', $business))->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->assertSee('<svg', false);
    $business->update(['is_verified' => false]);
    $this->get(route('businesses.promo-qr', $business))->assertNotFound();
    $this->get(route('profile'))->assertDontSee('Copy Profile Link');
});
