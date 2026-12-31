<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BusinessReview extends Model
{
    protected $fillable = ['business_id', 'user_id', 'review_verification_id', 'rating', 'comment'];

    protected static function booted(): void
    {
        static::created(fn (self $review) => UserActivity::create([
            'user_id' => $review->user_id,
            'business_id' => $review->business_id,
            'action' => 'reviewed',
        ]));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<ReviewVerification, $this> */
    public function verification(): BelongsTo
    {
        return $this->belongsTo(ReviewVerification::class, 'review_verification_id');
    }

    /** @return HasOne<BusinessReviewResponse, $this> */
    public function response(): HasOne
    {
        return $this->hasOne(BusinessReviewResponse::class, 'review_id');
    }

    /** @return HasMany<BusinessReviewVote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(BusinessReviewVote::class, 'review_id');
    }
}
