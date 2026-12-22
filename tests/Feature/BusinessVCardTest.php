<?php

use App\Models\Business;
use App\Models\User;
use App\Services\BusinessVCardGenerator;

function vCardBusiness(array $overrides = []): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Example, Inc.;',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'city' => 'Atlanta',
        'state' => 'GA',
        'address' => '123 Main St',
        'address_unit' => 'Suite 4',
        'zip' => '30303',
        'phone' => '(404)555-0100',
        'website' => 'https://example.com',
        'description' => 'A local business.',
        'is_verified' => true,
        'subscription_tier' => 'pro',
        'subscription_status' => 'active',
        'subscription_ends_at' => now()->addMonth(),
        ...$overrides,
    ]);
}

it('shows an embedded vCard QR code on the Pro business card', function () {
    $business = vCardBusiness();

    $this->get(route('businesses.card', $business))
        ->assertOk()
        ->assertSeeHtml('data-virtual-business-card')
        ->assertSeeHtml('data-vcard-qr-code')
        ->assertSee('Scan to save contact')
        ->assertSee('<a href="'.route('businesses.vcard', $business).'"', false)
        ->assertSee('<a href="tel:'.$business->phone.'"', false)
        ->assertSee('<a wire:navigate href="'.route('businesses.show', $business).'"', false);
});

it('generates a downloadable vCard contact', function () {
    $business = vCardBusiness();

    expect(app(BusinessVCardGenerator::class)->generate($business))
        ->toContain('BEGIN:VCARD')
        ->toContain('FN:Example\\, Inc.\\;')
        ->toContain('TEL;TYPE=WORK,VOICE:(404)555-0100');

    $this->get(route('businesses.vcard', $business))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/vcard; charset=utf-8')
        ->assertHeader('Content-Disposition', 'attachment; filename="example-inc.vcf"');
});

it('blocks virtual cards for non-Pro listings', function () {
    $business = vCardBusiness(['subscription_tier' => 'standard']);

    $this->get(route('businesses.show', $business))
        ->assertOk()
        ->assertDontSee('View virtual business card');
    $this->get(route('businesses.card', $business))->assertNotFound();
    $this->get(route('businesses.vcard', $business))->assertNotFound();
});
