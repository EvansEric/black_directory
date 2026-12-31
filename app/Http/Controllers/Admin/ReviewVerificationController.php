<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReviewVerification;
use App\Models\WorkflowNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReviewVerificationController extends Controller
{
    public function index(): View
    {
        return view('admin.review-verifications.index', [
            'verifications' => ReviewVerification::query()->where('status', 'pending')
                ->select(['id', 'business_id', 'user_id', 'status', 'transaction_reference', 'created_at'])
                ->with(['business', 'user'])->oldest()->orderBy('id')->paginate(15),
        ]);
    }

    public function evidence(Request $request, ReviewVerification $verification): Response
    {
        $this->authorizeDecision($request, $verification);
        abort_unless($verification->status === 'pending' && $verification->evidence !== null, 404);

        $evidence = base64_decode($verification->evidence, true);
        abort_if($evidence === false, 500, 'The evidence could not be decoded.');

        return response($evidence, 200, [
            'Content-Type' => $verification->evidence_type,
            'Content-Disposition' => 'attachment; filename="purchase-evidence"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function decide(Request $request, ReviewVerification $verification): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $verification, $data): void {
            $verification = ReviewVerification::query()->lockForUpdate()->findOrFail($verification->id);
            $this->authorizeDecision($request, $verification);
            abort_unless($verification->status === 'pending', 409, 'This request has already been decided.');

            $wasApproved = $data['decision'] === 'approved';
            $verification->update([
                'status' => $data['decision'],
                'transaction_hash' => $wasApproved ? $verification->transaction_hash : null,
                'transaction_reference' => null,
                'evidence' => null,
                'evidence_type' => null,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'admin_note' => filled($data['admin_note'] ?? null) ? trim($data['admin_note']) : null,
            ]);

            if ($wasApproved && $verification->draft_rating !== null && $verification->draft_comment !== null) {
                $verification->business->reviews()->create([
                    'user_id' => $verification->user_id,
                    'review_verification_id' => $verification->id,
                    'rating' => $verification->draft_rating,
                    'comment' => $verification->draft_comment,
                ]);
                $verification->update([
                    'status' => 'consumed',
                    'draft_rating' => null,
                    'draft_comment' => null,
                ]);
            }
            WorkflowNotification::create([
                'user_id' => $verification->user_id,
                'type' => $wasApproved ? 'review_approved' : 'review_rejected',
                'business_name' => $verification->business->name,
            ]);
        });

        return redirect()->route('admin.review-verifications.index')
            ->with(
                'status',
                $data['decision'] === 'approved'
                    ? 'Purchase approved and the verified review published.'
                    : 'Verification rejected and evidence deleted.',
            );
    }

    private function authorizeDecision(Request $request, ReviewVerification $verification): void
    {
        abort_unless(
            $verification->canBeReviewedBy($request->user()),
            403,
            'Another admin must review this request.',
        );
    }
}
