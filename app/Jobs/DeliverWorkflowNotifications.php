<?php

namespace App\Jobs;

use App\Models\WorkflowNotification;
use App\Notifications\BusinessStatusChanged;
use App\Notifications\ClaimDecision;
use App\Notifications\ReviewVerificationDecision;
use App\Notifications\SubscriptionPaymentFailed;
use App\Notifications\VerificationRenewed;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;
use UnexpectedValueException;

class DeliverWorkflowNotifications implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $uniqueFor = 900;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function handle(): void
    {
        $lock = Cache::lock('deliver-workflow-notifications', 80);
        if (! $lock->get()) {
            return;
        }

        try {
            $pending = WorkflowNotification::query()->with('user')->orderBy('id')->limit(20)->get();
            foreach ($pending as $item) {
                $notification = match ($item->type) {
                    'claim_approved' => new ClaimDecision($item->business_name, true),
                    'claim_rejected' => new ClaimDecision($item->business_name, false),
                    'review_approved' => new ReviewVerificationDecision($item->business_name, true),
                    'review_rejected' => new ReviewVerificationDecision($item->business_name, false),
                    'payment_failed' => new SubscriptionPaymentFailed($item->business_name),
                    'verification_renewed' => new VerificationRenewed($item->business_name),
                    'verification_approved' => new BusinessStatusChanged($item->business_name, true),
                    'verification_removed' => new BusinessStatusChanged($item->business_name, false),
                    default => throw new UnexpectedValueException('Unknown workflow notification type.'),
                };
                $item->user->notifyNow($notification);
                $item->delete();
            }
        } finally {
            $lock->release();
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Workflow notification delivery failed.', ['exception' => $exception]);
    }
}
