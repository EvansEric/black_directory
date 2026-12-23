<?php

namespace App\Http\Controllers;

use App\Models\BusinessClaim;
use App\Models\BusinessReview;
use Illuminate\Http\Request;
use JsonException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountDataExportController extends Controller
{
    /**
     * @throws JsonException
     */
    public function __invoke(Request $request): StreamedResponse
    {
        $user = $request->user();
        $userId = $user->getKey();

        $data = [
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only(['name', 'email', 'email_verified_at', 'created_at']),
            'preferences' => [
                'business_status_email_enabled' => $user->business_status_email_enabled,
            ],
            'businesses' => $user->businesses()->get([
                'name', 'category', 'location', 'address', 'phone', 'website', 'description', 'created_at',
            ])->toArray(),
            'saved_businesses' => $user->savedBusinesses()->get([
                'businesses.name', 'businesses.category', 'businesses.location',
            ])->toArray(),
            'reviews' => BusinessReview::query()
                ->with('business:id,name')
                ->where('user_id', $userId)
                ->get(['business_id', 'rating', 'comment', 'created_at'])
                ->map(fn (BusinessReview $review): array => [
                    'business' => $review->business?->name,
                    'rating' => $review->rating,
                    'comment' => $review->comment,
                    'created_at' => $review->created_at,
                ])->all(),
            'claims' => BusinessClaim::query()
                ->with('business:id,name')
                ->where('user_id', $userId)
                ->get(['business_id', 'status', 'message', 'created_at'])
                ->map(fn (BusinessClaim $claim): array => [
                    'business' => $claim->business?->name,
                    'status' => $claim->status,
                    'message' => $claim->message,
                    'created_at' => $claim->created_at,
                ])->all(),
        ];

        return response()->streamDownload(
            static function () use ($data): void {
                echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            },
            'noir-directory-account-data.json',
            ['Content-Type' => 'application/json'],
        );
    }
}
