<?php

use App\Jobs\DeliverWorkflowNotifications;
use App\Models\Business;
use App\Models\BusinessClaim;
use App\Models\ReviewVerification;
use App\Models\User;
use App\Models\WorkflowNotification;
use App\Notifications\ClaimDecision;
use App\Notifications\ReviewVerificationDecision;
use App\Notifications\SubscriptionPaymentFailed;
use App\Notifications\VerificationRenewed;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

function workflowBusiness(array $attributes = []): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Workflow Shop',
        'category' => 'Dining & Food',
        'location' => 'Houston, TX',
        'description' => 'A local business.',
        'is_verified' => true,
        ...$attributes,
    ]);
}

it('persists claim outcomes and delivers one decision to each claimant', function () {
    Notification::fake();
    $claimant = User::factory()->create();
    $other = User::factory()->create();
    $business = workflowBusiness(['is_claimed' => false]);
    $claim = BusinessClaim::create(['user_id' => $claimant->id, 'business_id' => $business->id, 'message' => 'I own it.', 'status' => 'pending']);
    BusinessClaim::create(['user_id' => $other->id, 'business_id' => $business->id, 'message' => 'I own it too.', 'status' => 'pending']);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->patch(route('admin.business-claims.update', $claim), ['decision' => 'approve'])->assertRedirect();
    expect(WorkflowNotification::query()->count())->toBe(2);
    (new DeliverWorkflowNotifications)->handle();
    Notification::assertSentTo($claimant, ClaimDecision::class, fn ($notification) => str_contains($notification->toMail($claimant)->subject, 'approved'));
    Notification::assertSentTo($other, ClaimDecision::class, fn ($notification) => str_contains($notification->toMail($other)->subject, 'not approved'));
    expect(WorkflowNotification::query()->count())->toBe(0);
});

it('persists review verification decisions before attempting delivery', function () {
    Notification::fake();
    $business = workflowBusiness();
    $customer = User::factory()->create();
    $verification = ReviewVerification::create([
        'business_id' => $business->id, 'user_id' => $customer->id, 'status' => 'pending',
    ]);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->post(route('admin.review-verifications.decide', $verification), ['decision' => 'rejected'])->assertRedirect();
    expect(WorkflowNotification::query()->where('type', 'review_rejected')->count())->toBe(1);
    (new DeliverWorkflowNotifications)->handle();
    Notification::assertSentTo($customer, ReviewVerificationDecision::class);
});

it('retains failed notification deliveries for retry', function () {
    Cache::forget('deliver-workflow-notifications');
    $user = User::factory()->create();
    $item = WorkflowNotification::create(['user_id' => $user->id, 'type' => 'payment_failed', 'business_name' => 'Shop']);
    $this->mock(Dispatcher::class)->shouldReceive('sendNow')->once()->andThrow(new RuntimeException('Mail unavailable'));

    expect(fn () => (new DeliverWorkflowNotifications)->handle())->toThrow(RuntimeException::class, 'Mail unavailable');
    $this->assertModelExists($item);
});

it('sends payment notifications as transactional mail', function () {
    Notification::fake();
    $user = User::factory()->create(['business_status_email_enabled' => false]);
    WorkflowNotification::create(['user_id' => $user->id, 'type' => 'payment_failed', 'business_name' => 'Shop']);
    (new DeliverWorkflowNotifications)->handle();
    Notification::assertSentTo($user, SubscriptionPaymentFailed::class);
});

it('queues a renewal notice while respecting the listing email preference', function () {
    Notification::fake();
    $business = workflowBusiness();
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->patch(route('admin.businesses.verification', $business), ['is_verified' => 1])->assertRedirect();
    expect(WorkflowNotification::query()->where('type', 'verification_renewed')->count())->toBe(1);
    (new DeliverWorkflowNotifications)->handle();
    Notification::assertSentTo($business->user, VerificationRenewed::class);
    $notice = new VerificationRenewed($business->name);
    $business->user->forceFill(['business_status_email_enabled' => false])->save();
    expect($notice->shouldSend($business->user, 'mail'))->toBeFalse();
});
