<?php

use App\Models\Business;
use App\Models\User;
use Livewire\Livewire;

it('explains listing verification, renewal, cancellation, and verification removal', function () {
    $this->get(route('listing-disclosure'))
        ->assertOk()
        ->assertSee('Listing and subscription disclosure')
        ->assertSee('Directory-seeded listings may appear before verification.')
        ->assertSee('A listing must be verified before its owner can start a paid plan.')
        ->assertSee('renew on the selected monthly or annual billing cycle until canceled')
        ->assertSee('selecting the Free plan')
        ->assertSee('does not automatically cancel an existing subscription');
});

it('links to the disclosure from the footer, pricing page, and plan dialog', function () {
    $url = route('listing-disclosure');

    $this->get(route('home'))->assertSee('wire:navigate href="'.$url.'"', false);
    $this->get(route('pricing'))->assertSee('wire:navigate href="'.$url.'"', false);
    $owner = User::factory()->create();
    Business::create([
        'user_id' => $owner->id,
        'name' => 'Verified Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A verified listing.',
        'is_verified' => true,
    ]);

    Livewire::actingAs($owner)->test('subscription-modal')
        ->assertSee('<a href="'.$url.'" target="_blank"', false)
        ->call('selectTier', 'standard')
        ->assertSee('renew on the selected billing cycle until canceled');
});
