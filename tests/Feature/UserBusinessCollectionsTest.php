<?php

use App\Models\Business;
use App\Models\User;
use App\Models\UserBusinessCollection;
use App\Models\WorkflowNotification;

function collectionBusiness(): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Favorite Shop',
        'category' => 'Dining & Food',
        'city' => 'Houston',
        'state' => 'TX',
        'description' => 'A local business.',
        'is_verified' => true,
    ]);
}

it('organizes saved businesses privately and allows revocable unlisted sharing', function () {
    $user = User::factory()->create();
    $business = collectionBusiness();
    $user->savedBusinesses()->attach($business);

    $this->actingAs($user)->post(route('saved-collections.store'), ['name' => 'Weekend'])->assertRedirect();
    $collection = $user->savedCollections()->firstOrFail();
    expect($collection->share_token)->toBeNull();
    $this->post(route('saved-collections.add', $collection), ['business_id' => $business->id])->assertRedirect();
    $this->get(route('saved-collections.index'))->assertSee('Weekend')->assertSee('Favorite Shop');
    $this->patch(route('saved-collections.rename', $collection), ['name' => 'Favorites'])->assertRedirect();
    expect($collection->fresh()->name)->toBe('Favorites');

    $this->patch(route('saved-collections.sharing', $collection), ['enabled' => 1])->assertRedirect();
    $token = $collection->fresh()->share_token;
    auth()->logout();
    $shared = $this->get(route('saved-collections.shared', $token))->assertOk()->assertSee('Favorite Shop')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertDontSee('<script', false);
    expect($shared->headers->get('Cache-Control'))->toContain('no-store', 'private');

    $business->update(['is_verified' => false]);
    $this->get(route('saved-collections.shared', $token))->assertDontSee('Favorite Shop');
    $this->actingAs($user)->get(route('saved-collections.index'))->assertSee('Listing no longer public')->assertDontSee('Favorite Shop');
    $this->delete(route('saved-collections.remove', [$collection, $business->id]))->assertRedirect();
    expect($collection->businesses()->count())->toBe(0);
    $this->actingAs($user)->patch(route('saved-collections.sharing', $collection), ['enabled' => 0])->assertRedirect();
    $this->get(route('saved-collections.shared', $token))->assertNotFound();
});

it('prevents another user from modifying collections and only accepts saved public businesses', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $business = collectionBusiness();
    $collection = $owner->savedCollections()->create(['name' => 'Private']);

    $this->actingAs($other)->post(route('saved-collections.add', $collection), ['business_id' => $business->id])->assertNotFound();
    $this->patch(route('saved-collections.sharing', $collection), ['enabled' => 1])->assertNotFound();
    $this->delete(route('saved-collections.destroy', $collection))->assertNotFound();
    $this->actingAs($owner)->post(route('saved-collections.add', $collection), ['business_id' => $business->id])->assertNotFound();
    expect($collection->businesses()->count())->toBe(0);
});

it('includes collections in account exports and removes them with the account', function () {
    $user = User::factory()->create();
    $business = collectionBusiness();
    $collection = $user->savedCollections()->create(['name' => 'Weekend']);
    $collection->businesses()->attach($business);
    $collection->forceFill(['share_token' => str_repeat('a', 64)])->save();
    WorkflowNotification::create(['user_id' => $user->id, 'type' => 'payment_failed', 'business_name' => 'Favorite Shop']);

    $response = $this->actingAs($user)->get(route('settings.export'))->assertOk();
    $data = json_decode($response->streamedContent(), true, 512, JSON_THROW_ON_ERROR);
    expect($data['saved_collections'][0]['name'])->toBe('Weekend')
        ->and($data['saved_collections'][0]['businesses'][0]['name'])->toBe('Favorite Shop')
        ->and($data['pending_notifications'][0]['type'])->toBe('payment_failed')
        ->and($response->streamedContent())->not->toContain(str_repeat('a', 64));

    $user->delete();
    expect(UserBusinessCollection::query()->find($collection->id))->toBeNull();
    expect(WorkflowNotification::query()->count())->toBe(0);
});
