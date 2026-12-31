<?php

use App\Models\Business;
use App\Models\ListingReport;
use App\Models\User;

function reportedBusiness(): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Reported Shop',
        'category' => 'Dining & Food',
        'city' => 'Houston',
        'state' => 'TX',
        'address' => '123 Main St',
        'zip' => '77001',
        'description' => 'A local business.',
        'is_verified' => true,
    ]);
}

it('allows visitors to report duplicate listings and queues reports for admins', function () {
    $business = reportedBusiness();
    $this->post(route('businesses.report', $business), [
        'reason' => 'duplicate',
        'details' => '<script>alert(1)</script>',
    ])->assertRedirect();

    $report = ListingReport::query()->firstOrFail();
    expect($report->status)->toBe('pending');
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('admin.listing-reports.index'))
        ->assertOk()
        ->assertSee($business->name)
        ->assertSee('Duplicate')
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('restricts report review to admins and records a decision without changing the listing', function () {
    $business = reportedBusiness();
    $report = ListingReport::create(['business_id' => $business->id, 'reason' => 'closed']);
    $customer = User::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($customer)->get(route('admin.listing-reports.index'))->assertForbidden();
    $this->patch(route('admin.listing-reports.update', $report), ['decision' => 'resolved'])->assertForbidden();
    $this->actingAs($admin)->patch(route('admin.listing-reports.update', $report), ['decision' => 'invalid'])
        ->assertSessionHasErrors('decision');
    $this->patch(route('admin.listing-reports.update', $report), ['decision' => 'resolved'])->assertRedirect();

    expect($report->fresh()->status)->toBe('resolved')
        ->and($report->fresh()->reviewed_by)->toBe($admin->id)
        ->and($report->fresh()->reviewed_at)->not->toBeNull()
        ->and($business->fresh()->is_verified)->toBeTrue();
    $this->get(route('admin.listing-reports.index'))->assertDontSee($business->name);
    $this->patch(route('admin.listing-reports.update', $report), ['decision' => 'dismissed'])->assertStatus(409);
    expect($report->fresh()->status)->toBe('resolved');
});
