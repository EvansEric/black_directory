<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessReview;
use App\Models\BusinessReviewResponse;
use App\Models\BusinessReviewVote;
use App\Models\ListingReport;
use App\Models\ReviewVerification;
use App\Services\ReceiptScanner;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function index(Request $request, Business $business): View
    {
        abort_unless($business->is_verified, 404);
        $business->load('user');
        $sort = $request->validate(['sort' => ['nullable', 'in:newest,highest,lowest,helpful']])['sort'] ?? 'newest';
        $reviews = $business->reviews()->with(['user', 'verification', 'response', 'votes']);
        $reviews = match ($sort) {
            'highest' => $reviews->orderByDesc('rating')->latest(),
            'lowest' => $reviews->orderBy('rating')->latest(),
            'helpful' => $reviews->withCount(['votes as helpful_count' => fn ($query) => $query->where('helpful', true)])
                ->orderByDesc('helpful_count')->latest(),
            default => $reviews->latest(),
        };

        return view('reviews.index', [
            'business' => $business,
            'reviews' => $reviews->paginate(10)->withQueryString(),
            'sort' => $sort,
        ]);
    }

    public function report(Request $request, Business $business): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'in:incorrect_information,closed,ownership,duplicate,fraud,other'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);

        ListingReport::create([
            'business_id' => $business->id,
            'user_id' => $request->user()?->id,
            'reason' => $data['reason'],
            'details' => filled($data['details'] ?? null) ? trim($data['details']) : null,
        ]);

        return back()->with('status', 'Your report was submitted for review.');
    }

    public function vote(Request $request, BusinessReview $review): RedirectResponse
    {
        $data = $request->validate(['helpful' => ['required', 'boolean']]);
        BusinessReviewVote::query()->updateOrCreate(
            ['review_id' => $review->id, 'user_id' => $request->user()->id],
            ['helpful' => (bool) $data['helpful']],
        );

        return back();
    }

    public function respond(Request $request, BusinessReview $review): RedirectResponse
    {
        $business = $review->business;
        abort_unless(
            $request->user()->is_admin
            || $request->user()->is_super_admin
            || $request->user()->id === $business->user_id,
            403,
        );
        $data = $request->validate(['response' => ['required', 'string', 'min:10', 'max:2000']]);
        BusinessReviewResponse::query()->updateOrCreate(
            ['review_id' => $review->id],
            ['user_id' => $request->user()->id, 'response' => trim($data['response'])],
        );

        return back()->with('status', 'Your response was published.');
    }

    public function create(Request $request, Business $business): View
    {
        $this->authorizeCustomer($request, $business);

        return view('reviews.create', [
            'business' => $business,
            'verifications' => $business->reviewVerifications()
                ->where('user_id', $request->user()->id)
                ->select(['id', 'business_id', 'user_id', 'status', 'created_at'])
                ->with('review')
                ->latest()->orderByDesc('id')->paginate(10),
        ]);
    }

    public function requestVerification(Request $request, Business $business, ReceiptScanner $scanner): RedirectResponse
    {
        $this->authorizeCustomer($request, $business);
        abort_unless($request->user()->hasVerifiedEmail(), 403, 'Verify your email address before submitting evidence.');

        $data = $request->validate([
            'transaction_reference' => ['required', 'string', 'max:120'],
            'evidence' => ['required', 'file', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:5120'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['required', 'string', 'min:20', 'max:2000'],
        ]);

        $reference = trim($data['transaction_reference']);
        $comment = trim($data['comment']);
        if ($reference === '') {
            throw ValidationException::withMessages(['transaction_reference' => 'Enter a receipt or booking reference.']);
        }
        if ($comment === '') {
            throw ValidationException::withMessages(['comment' => 'Write at least 20 characters about your experience.']);
        }

        $normalizedReference = preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($reference)));
        if (strlen($normalizedReference) < 4) {
            throw ValidationException::withMessages(['transaction_reference' => 'The reference must contain at least four letters or digits.']);
        }

        $hash = hash_hmac('sha256', $normalizedReference, config('app.key'));
        $legacyHash = hash_hmac('sha256', mb_strtolower($reference), config('app.key'));
        $file = $request->file('evidence');

        if ($business->reviewVerifications()->whereIn('transaction_hash', [$hash, $legacyHash])->exists()) {
            throw ValidationException::withMessages(['transaction_reference' => 'This reference has already been submitted for this business.']);
        }

        if (! $scanner->matches($file, $business->name, $reference)) {
            throw ValidationException::withMessages(['evidence' => 'Could not find the business name, reference and date on the first page. Upload a clear receipt and try again.']);
        }

        try {
            DB::transaction(function () use ($business, $request, $data, $comment, $hash): BusinessReview {
                $verification = $business->reviewVerifications()->create([
                    'user_id' => $request->user()->id,
                    'transaction_hash' => $hash,
                    'status' => 'consumed',
                    'verification_method' => 'receipt_scan',
                ]);

                return $business->reviews()->create([
                    'user_id' => $request->user()->id,
                    'review_verification_id' => $verification->id,
                    'rating' => $data['rating'],
                    'comment' => $comment,
                ]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! $business->reviewVerifications()->where('transaction_hash', $hash)->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages(['transaction_reference' => 'This reference has already been submitted for this business.']);
        }

        return redirect()->route('reviews.create', $business)
            ->with('status', 'Your receipt-checked review has been published.');
    }

    public function store(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeCustomer($request, $business);
        abort_unless($request->user()->hasVerifiedEmail(), 403, 'Verify your email address before submitting a review.');

        $data = $request->validate([
            'verification_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $business, $data): void {
            $verification = ReviewVerification::query()->lockForUpdate()
                ->whereKey($data['verification_id'])
                ->where('business_id', $business->id)
                ->where('user_id', $request->user()->id)
                ->firstOrFail();

            if ($verification->status !== 'approved' || $verification->review()->exists()) {
                throw ValidationException::withMessages(['verification_id' => 'This purchase is not available for a review.']);
            }

            $business->reviews()->create([
                'user_id' => $request->user()->id,
                'review_verification_id' => $verification->id,
                'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null,
            ]);
            $verification->update(['status' => 'consumed']);
        });

        return redirect()->route('reviews.create', $business)
            ->with('status', 'Your verified review has been published.');
    }

    private function authorizeCustomer(Request $request, Business $business): void
    {
        abort_unless($business->is_verified, 404);
        abort_if($business->user_id === $request->user()->id, 403, 'You cannot review your own business.');
    }
}
