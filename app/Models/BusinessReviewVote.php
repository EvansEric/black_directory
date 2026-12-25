<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessReviewVote extends Model
{
    protected $fillable = ['review_id', 'user_id', 'helpful'];

    protected function casts(): array
    {
        return ['helpful' => 'boolean'];
    }

    /** @return BelongsTo<BusinessReview, $this> */
    public function review(): BelongsTo
    {
        return $this->belongsTo(BusinessReview::class, 'review_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
