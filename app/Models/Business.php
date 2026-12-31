<?php

namespace App\Models;

use App\Services\CustomPageAssets;
use App\Services\SubscriptionGating;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Cashier\Billable;

/**
 * @property-read float|string|null $reviews_avg_rating
 */
class Business extends Model
{
    /** @use HasFactory<Factory<Business>> */
    use Billable, HasFactory;

    public const DEFAULT_IMAGE_PATH = 'images/default_image_for_businesses.jpeg';

    public const VERIFICATION_CHECKS = [
        'ownership' => 'Ownership',
        'address' => 'Address',
        'phone' => 'Phone',
        'website' => 'Website',
    ];

    protected $fillable = [
        'user_id',
        'name',
        'category',
        'location',
        'city',
        'state',
        'address',
        'address_unit',
        'zip',
        'latitude',
        'longitude',
        'phone',
        'website',
        'facebook_url',
        'instagram_url',
        'x_url',
        'tiktok_url',
        'custom_slug',
        'custom_page',
        'custom_page_draft',
        'image',
        'food_photos',
        'youtube_videos',
        'description',
        'has_rich_description',
        'rating',
        'reviews_count',
        'featured',
        'is_verified',
        'is_claimed',
        'perk_title',
        'perk_description',
        'tags',
        'free_parking',
        'insurance_types',
        'subscription_tier',
        'billing_cycle',
        'stripe_id',
        'subscription_status',
        'subscription_ends_at',
    ];

    public function setDirectoryPublishedAtAttribute(?DateTimeInterface $value): void
    {
        $this->attributes['directory_published_at'] = $value?->format('Y-m-d H:i:s.u');
    }

    /** @var list<string> */
    public const CATEGORIES = [
        'Dining & Food',
        'Beauty & Barber',
        'Professional Services',
        'Retail & Fashion',
        'Health & Wellness',
        'Arts & Creative',
        'Automotive & Transport',
        'Home & Trades',
        'Real Estate & Property',
        'Pet Care & Services',
        'Cleaning & Maintenance',
        'IT & Tech Solutions',
        'Legal & Financial',
        'Insurance',
        'Security & Protection Services',
        'Marketing & Media',
        'Education & Instruction',
        'Agriculture',
        'Travel & Lodging',
        'Sports & Recreation',
        'Entertainment & Events',
        'Non-Profit & Community',
    ];

    /** @var array<string, string> */
    public const INSURANCE_TYPES = [
        'auto' => 'Auto',
        'home' => 'Home',
        'commercial' => 'Commercial',
        'life' => 'Life',
        'health' => 'Health',
        'pet' => 'Pet',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $business): void {
            $business->is_claimed ??= true;
            if (blank($business->slug)) {
                $base = Str::limit(Str::slug($business->name), 200, '');
                $base = $base === '' || ctype_digit($base) ? 'business-'.$base : $base;
                $slug = $base;
                $suffix = 2;
                while (static::query()->where('slug', $slug)->exists()) {
                    $slug = $base.'-'.$suffix++;
                }
                $business->slug = $slug;
            }
        });

        // The combined "City, ST" label stays in sync for search and display.
        static::saving(function (self $business): void {
            $wasPublic = $business->exists && ((bool) $business->getRawOriginal('is_verified') || (bool) $business->getRawOriginal('is_seeded'));
            if ($business->exists && $business->is_seeded && (
                $business->isDirty('user_id') || ($business->isDirty('is_claimed') && $business->is_claimed)
            )) {
                $business->is_seeded = false;
            }
            if ($business->is_claimed === false) {
                $business->is_verified = false;
            }
            $isPublic = $business->is_verified || $business->is_seeded;
            if ($isPublic && ! $wasPublic) {
                $business->directory_published_at = now();
            } elseif (! $isPublic) {
                $business->directory_published_at = null;
            }
            if ($business->isDirty('is_verified')) {
                $business->verification_expires_at = $business->is_verified ? now()->addYear() : null;
                if (! $business->is_verified) {
                    $business->verification_checks = null;
                    $business->reverification_requested_at = null;
                }
            }
            if ($business->exists && is_array($business->verification_checks)) {
                $changedChecks = [];
                foreach ([
                    'ownership' => ['user_id'],
                    'address' => ['address', 'address_unit', 'city', 'state', 'zip'],
                    'phone' => ['phone'],
                    'website' => ['website'],
                ] as $check => $fields) {
                    if ($business->isDirty($fields)) {
                        $changedChecks[] = $check;
                    }
                }
                $business->verification_checks = array_values(array_diff($business->verification_checks, $changedChecks));
            }
            if ($business->exists && $business->isDirty(['address', 'address_unit', 'city', 'state', 'zip', 'location'])) {
                $business->geocode_attempted_at = null;
            }
            if (strtolower(trim((string) $business->city)) === 'sugarland') {
                $business->city = 'Sugar Land';
            }
            if (filled($business->city) && filled($business->state)) {
                $business->location = trim($business->city).', '.strtoupper(trim($business->state));
            }
        });

        static::deleting(function (self $business): void {
            $assets = app(CustomPageAssets::class);
            $customPage = is_array($business->custom_page) ? $business->custom_page : [];
            $paths = [
                ...(is_array($business->food_photos) ? $business->food_photos : []),
                ...$assets->paths($business->custom_page_draft),
                $customPage['hero_image'] ?? null,
                ...(is_array($customPage['gallery'] ?? null) ? $customPage['gallery'] : []),
            ];

            if (is_array($customPage['menus'] ?? null)) {
                foreach ($customPage['menus'] as $menu) {
                    if (is_array($menu)) {
                        $paths[] = $menu['path'] ?? null;
                    }
                }
            }

            $paths = array_values(array_filter(
                $paths,
                fn (mixed $path): bool => is_string($path) && filled($path) && ! str_starts_with($path, 'http') && ! $assets->isDraftPath($business, $path),
            ));

            Storage::disk('public')->delete($paths);
            $assets->deletePublishedPaths($business, $paths);
            $assets->deleteDraftPaths($business, $assets->paths($business->custom_page_draft));

            $business->deleteImageIfUnused($business->image);
        });
    }

    protected $casts = [
        'tags' => 'array',
        'custom_page' => 'array',
        'custom_page_draft' => 'array',
        'food_photos' => 'array',
        'youtube_videos' => 'array',
        'featured' => 'boolean',
        'has_rich_description' => 'boolean',
        'is_verified' => 'boolean',
        'verification_expires_at' => 'datetime',
        'reverification_requested_at' => 'datetime',
        'directory_published_at' => 'datetime',
        'geocode_attempted_at' => 'datetime',
        'verification_checks' => 'array',
        'is_claimed' => 'boolean',
        'is_seeded' => 'boolean',
        'free_parking' => 'boolean',
        'insurance_types' => 'array',
        'latitude' => 'float',
        'longitude' => 'float',
        'rating' => 'decimal:1',
        'subscription_ends_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        if ($field === null && ctype_digit((string) $value)) {
            return $this->whereKey($value)->first();
        }

        return static::query()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    /** @return HasMany<BusinessReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(BusinessReview::class);
    }

    public function streetAddress(): ?string
    {
        $address = collect([$this->address, $this->address_unit])
            ->filter(fn ($part) => filled($part))
            ->map(fn (string $part): string => trim($part))
            ->implode(', ');

        return $address !== '' ? $address : null;
    }

    public function canEditCustomPage(?User $user): bool
    {
        return $user !== null
            && ($this->user_id === $user->id || $user->is_admin || $user->is_super_admin)
            && $this->canAccessCustomPage();
    }

    /** @return HasMany<ReviewVerification, $this> */
    public function reviewVerifications(): HasMany
    {
        return $this->hasMany(ReviewVerification::class);
    }

    // CamelCase accessors to fulfill API requirements ($business->subscriptionTier, etc.)
    public function getSubscriptionTierAttribute(): string
    {
        return $this->attributes['subscription_tier'] ?? SubscriptionGating::TIER_FREE;
    }

    public function setSubscriptionTierAttribute(?string $value): void
    {
        $this->attributes['subscription_tier'] = $value ?? SubscriptionGating::TIER_FREE;
    }

    public function getBillingCycleAttribute(): ?string
    {
        return $this->attributes['billing_cycle'] ?? null;
    }

    public function setBillingCycleAttribute(?string $value): void
    {
        $this->attributes['billing_cycle'] = $value;
    }

    public function stripeEmail(): ?string
    {
        return $this->user?->email;
    }

    public function stripeName(): ?string
    {
        return $this->name;
    }

    /**
     * @return array<string, string>
     */
    public function stripeMetadata(): array
    {
        return ['business_id' => (string) $this->id];
    }

    public function getSubscriptionStatusAttribute(): string
    {
        return $this->attributes['subscription_status'] ?? 'active';
    }

    public function setSubscriptionStatusAttribute(?string $value): void
    {
        $this->attributes['subscription_status'] = $value ?? 'active';
    }

    // Feature gating helpers
    public function hasActiveSubscription(): bool
    {
        return SubscriptionGating::hasActiveSubscription($this);
    }

    public function canAccessLogo(): bool
    {
        if ($this->user?->is_admin) {
            return true;
        }

        return SubscriptionGating::canAccessLogo($this);
    }

    public function imageUrl(): ?string
    {
        if ($this->image === self::DEFAULT_IMAGE_PATH) {
            return asset(self::DEFAULT_IMAGE_PATH);
        }

        return filled($this->image)
            ? Storage::disk(config('filesystems.business_image_disk'))->url($this->image)
            : null;
    }

    public function availableImageUrl(): ?string
    {
        if (blank($this->image) || $this->image === self::DEFAULT_IMAGE_PATH) {
            return $this->imageUrl();
        }

        return Storage::disk(config('filesystems.business_image_disk'))->exists($this->image)
            ? $this->imageUrl()
            : null;
    }

    public function deleteImageIfUnused(?string $path): void
    {
        if (blank($path) || $path === self::DEFAULT_IMAGE_PATH || str_starts_with($path, 'http')) {
            return;
        }

        if (static::query()->where('image', $path)->whereKeyNot($this->getKey())->exists()) {
            return;
        }

        Storage::disk(config('filesystems.business_image_disk'))->delete($path);
    }

    /**
     * The address shown to visitors: the masked /b/{slug} link when set, else the website itself.
     */
    public function websiteLink(): ?string
    {
        if (! $this->canAccessCustomUrl() || blank($this->website)) {
            return null;
        }

        return $this->is_verified && filled($this->custom_slug) ? route('business.link', $this->custom_slug) : $this->website;
    }

    public function canAccessCustomUrl(): bool
    {
        if ($this->user?->is_admin) {
            return true;
        }

        return SubscriptionGating::canAccessCustomUrl($this);
    }

    public function canAccessCustomPage(): bool
    {
        if ($this->user?->is_admin) {
            return true;
        }

        return SubscriptionGating::canAccessCustomPage($this);
    }

    public function canAccessSocialLinks(): bool
    {
        if ($this->user?->is_admin) {
            return true;
        }

        return SubscriptionGating::canAccessSocialLinks($this);
    }

    public function hasAvailablePerk(): bool
    {
        return filled($this->perk_title)
            && ($this->user?->is_admin || SubscriptionGating::canAccessCommunityPerks($this));
    }

    /**
     * Match the Standard feature entitlement before pagination, including an owner's Pro listing.
     *
     * @param  Builder<Business>  $query
     * @return Builder<Business>
     */
    public function scopeWithAvailablePerk(Builder $query): Builder
    {
        $now = now()->toDateTimeString();

        return $query->whereNotNull('businesses.perk_title')->where('businesses.perk_title', '!=', '')
            ->whereRaw("(
                EXISTS (SELECT 1 FROM users WHERE users.id = businesses.user_id AND users.is_admin = 1)
                OR (businesses.is_verified = 1 AND (
                    (LOWER(COALESCE(businesses.subscription_tier, 'free')) IN ('standard', 'basic', 'pro', 'featured')
                        AND (LOWER(COALESCE(businesses.subscription_status, 'active')) = 'active' OR businesses.subscription_ends_at > ?))
                    OR EXISTS (SELECT 1 FROM users WHERE users.id = businesses.user_id
                        AND LOWER(COALESCE(users.complimentary_plan_tier, 'free')) IN ('standard', 'pro'))
                    OR EXISTS (SELECT 1 FROM businesses AS perk_plan_business
                        WHERE perk_plan_business.user_id = businesses.user_id AND perk_plan_business.is_verified = 1
                        AND LOWER(COALESCE(perk_plan_business.subscription_tier, 'free')) IN ('pro', 'featured')
                        AND (LOWER(COALESCE(perk_plan_business.subscription_status, 'active')) = 'active' OR perk_plan_business.subscription_ends_at > ?))
                ))
            )", [$now, $now]);
    }

    /**
     * @return array<string, array{url: string, icon: string}>
     */
    public function availableSocialLinks(): array
    {
        if (! $this->canAccessSocialLinks()) {
            return [];
        }

        return collect([
            'Facebook' => ['url' => $this->facebook_url, 'icon' => 'fa-brands fa-facebook'],
            'Instagram' => ['url' => $this->instagram_url, 'icon' => 'fa-brands fa-instagram'],
            'X' => ['url' => $this->x_url, 'icon' => 'fa-brands fa-x-twitter'],
            'TikTok' => ['url' => $this->tiktok_url, 'icon' => 'fa-brands fa-tiktok'],
        ])
            ->filter(fn (array $link): bool => filled($link['url']))
            ->all();
    }

    public function canAccessDescription(): bool
    {
        if ($this->user?->is_admin) {
            return true;
        }

        return SubscriptionGating::canAccessDescription($this);
    }

    public function canAccessFoodPhotos(): bool
    {
        if ($this->category !== 'Dining & Food') {
            return false;
        }

        if ($this->user?->is_admin) {
            return true;
        }

        return SubscriptionGating::canAccessFoodPhotos($this);
    }

    /**
     * @return list<string>
     */
    public function availableFoodPhotos(): array
    {
        if (! $this->canAccessFoodPhotos()) {
            return [];
        }

        return array_values(collect($this->food_photos ?? [])
            ->filter(fn ($path) => is_string($path) && filled($path))
            ->values()
            ->all());
    }

    public function canAccessVCard(): bool
    {
        if ($this->user?->is_admin) {
            return true;
        }

        return SubscriptionGating::canAccessVCard($this);
    }

    public function isFeatured(): bool
    {
        return SubscriptionGating::canAccessPrioritySearch($this);
    }

    public function canAccessPrioritySearch(): bool
    {
        if ($this->user?->is_admin) {
            return true;
        }

        return SubscriptionGating::canAccessPrioritySearch($this);
    }

    /**
     * Filter food listings by whether they offer free parking.
     *
     * @param  Builder<Business>  $query
     * @return Builder<Business>
     */
    public function scopeWithFreeParking(Builder $query, bool $hasFreeParking = true): Builder
    {
        return $query->where('free_parking', $hasFreeParking);
    }

    /**
     * @param  Builder<Business>  $query
     * @return Builder<Business>
     */
    public function scopeOfferingInsurance(Builder $query, string $type): Builder
    {
        return $query->whereJsonContains('insurance_types', $type);
    }

    /**
     * Adds a distance_miles column (great-circle, miles) and optionally limits to a radius.
     *
     * @param  Builder<Business>  $query
     * @return Builder<Business>
     */
    public function scopeNearby(Builder $query, float $latitude, float $longitude, ?int $miles = null): Builder
    {
        $rad = 0.017453292519943295;
        $distance = '(7917.5 * asin(sqrt(
            power(sin((businesses.latitude * ? - ?) / 2), 2)
            + cos(businesses.latitude * ?) * ? * power(sin((businesses.longitude * ? - ?) / 2), 2)
        )))';
        $bindings = [$rad, $latitude * $rad, $rad, cos($latitude * $rad), $rad, $longitude * $rad];

        $query->select('businesses.*')->selectRaw("{$distance} as distance_miles", $bindings);

        if ($miles !== null) {
            $query->whereNotNull('businesses.latitude')
                ->whereNotNull('businesses.longitude')
                ->whereRaw("{$distance} <= ?", [...$bindings, $miles]);
        }

        return $query;
    }

    /**
     * Featured listings first, then closest first; listings without coordinates go last within each group.
     *
     * @param  Builder<Business>  $query
     * @return Builder<Business>
     */
    public function scopeOrderedByDistance(Builder $query): Builder
    {
        return $query->orderedFeaturedFirst()->orderByRaw('distance_miles IS NULL')->orderBy('distance_miles');
    }

    /**
     * @param  Builder<Business>  $query
     * @return Builder<Business>
     */
    public function scopeOrderedFeaturedFirst(Builder $query): Builder
    {
        return $query->orderByRaw("
            CASE
                WHEN is_verified = 1
                    AND (
                        (
                            LOWER(COALESCE(subscription_tier, 'free')) IN ('pro', 'featured')
                            AND (LOWER(COALESCE(subscription_status, 'active')) = 'active' OR subscription_ends_at > ?)
                        )
                        OR EXISTS (
                            SELECT 1
                            FROM users
                            WHERE users.id = businesses.user_id
                                AND LOWER(COALESCE(users.complimentary_plan_tier, 'free')) = 'pro'
                        )
                    )
                THEN 0
                ELSE 1
            END
        ", [now()->toDateTimeString()]);
    }

    /**
     * @param  Builder<Business>  $query
     * @return Builder<Business>
     */
    public function scopeOrderedByTier(Builder $query, string $secondarySort = 'featured'): Builder
    {
        $query->orderedFeaturedFirst();

        if ($secondarySort === 'name') {
            return $query->orderBy('name');
        }

        if ($secondarySort === 'rating') {
            // A five-review prior at 3.5 stars reduces the impact of a single rating.
            return $query
                ->orderByRaw('(SELECT COUNT(*) FROM business_reviews WHERE business_reviews.business_id = businesses.id) = 0')
                ->orderByRaw('(SELECT (COALESCE(SUM(rating), 0) + 17.5) / (COUNT(*) + 5.0) FROM business_reviews WHERE business_reviews.business_id = businesses.id) DESC')
                ->orderByDesc('created_at');
        }

        $now = now()->toDateTimeString();

        $query->orderByRaw("
            CASE
                WHEN is_verified = 1
                    AND (
                        (
                            LOWER(COALESCE(subscription_tier, 'free')) IN ('standard', 'basic')
                            AND (LOWER(COALESCE(subscription_status, 'active')) = 'active' OR subscription_ends_at > ?)
                        )
                        OR EXISTS (
                            SELECT 1
                            FROM users
                            WHERE users.id = businesses.user_id
                                AND LOWER(COALESCE(users.complimentary_plan_tier, 'free')) IN ('standard', 'pro')
                        )
                    ) THEN 2
                ELSE 1
            END DESC
        ", [$now]);

        return $query->orderByDesc('created_at');
    }

    /**
     * @param  Builder<Business>  $query
     * @return Builder<Business>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('businesses.is_verified', true)
            ->orWhere('businesses.is_seeded', true));
    }

    public function isPubliclyVisible(): bool
    {
        return $this->is_verified || $this->is_seeded;
    }

    public function verificationExpired(): bool
    {
        return $this->is_verified && $this->verification_expires_at?->isPast() === true;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
