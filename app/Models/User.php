<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $google_id
 * @property string|null $avatar
 * @property bool $is_admin
 * @property bool $is_super_admin
 * @property bool $is_active
 * @property bool $business_status_email_enabled
 * @property int $auth_session_version
 * @property string|null $complimentary_plan_tier
 * @property string|null $pending_stripe_session_id
 * @property string|null $pending_plan_tier
 * @property string|null $pending_billing_cycle
 * @property Carbon|null $pending_plan_ends_at
 * @property CarbonInterface|null $paid_trial_started_at
 * @property CarbonInterface|null $checkout_expires_at
 * @property int|null $checkout_business_id
 * @property string|null $checkout_token
 * @property string|null $checkout_tier
 * @property string|null $checkout_cycle
 * @property string|null $checkout_session_id
 * @property string|null $checkout_session_url
 * @property string|null $two_factor_secret
 * @property array<int, string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'google_id', 'avatar', 'is_admin', 'is_active', 'is_super_admin'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'checkout_token', 'checkout_session_id', 'checkout_session_url'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'is_active' => true,
        'auth_session_version' => 0,
        'business_status_email_enabled' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'business_status_email_enabled' => 'boolean',
            'is_super_admin' => 'boolean',
            'auth_session_version' => 'integer',
            'checkout_business_id' => 'integer',
            'checkout_session_url' => 'encrypted',
            'pending_plan_ends_at' => 'datetime',
            'paid_trial_started_at' => 'datetime',
            'checkout_expires_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * @return HasMany<Business, $this>
     */
    public function businesses(): HasMany
    {
        return $this->hasMany(Business::class);
    }

    /**
     * Businesses this user has saved.
     *
     * @return BelongsToMany<Business, $this>
     */
    public function savedBusinesses(): BelongsToMany
    {
        return $this->belongsToMany(Business::class, 'business_favorites')->withTimestamps();
    }

    /** @return HasMany<UserBusinessCollection, $this> */
    public function savedCollections(): HasMany
    {
        return $this->hasMany(UserBusinessCollection::class);
    }

    /** @return HasMany<SavedSearch, $this> */
    public function savedSearches(): HasMany
    {
        return $this->hasMany(SavedSearch::class);
    }

    /** @return HasMany<UserActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(UserActivity::class);
    }
}
