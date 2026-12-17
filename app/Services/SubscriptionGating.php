<?php

namespace App\Services;

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Carbon;

class SubscriptionGating
{
    public const TIER_FREE = 'free';

    public const TIER_STANDARD = 'standard';

    public const TIER_PRO = 'pro';

    /** Maximum businesses an owner may list, by their highest active tier (null = unlimited). */
    public const BUSINESS_LIMITS = [
        self::TIER_FREE => 1,
        self::TIER_STANDARD => 1,
        self::TIER_PRO => 5,
    ];

    public const TIERS = [
        self::TIER_FREE => [
            'key' => self::TIER_FREE,
            'name' => 'Free',
            'monthly_price' => 0,
            'annual_price' => 0,
            'features' => ['1 Business Listing', 'Business Profile & Directory Placement', 'Business Contact Information', 'Logo & Business Image'],
            'priority' => 0,
        ],
        self::TIER_STANDARD => [
            'key' => self::TIER_STANDARD,
            'name' => 'Standard',
            'monthly_price' => 4.99,
            'annual_price' => 47.90,
            'stripe_monthly_price_id' => 'price_standard_monthly',
            'stripe_annual_price_id' => 'price_standard_annual',
            'features' => ['1 Business Listing', 'Custom Link', 'Logo Upload', 'Dining & Food Photo Gallery', 'Business Description', 'Social Media Links', 'Community Perks'],
            'priority' => 1,
        ],
        self::TIER_PRO => [
            'key' => self::TIER_PRO,
            'name' => 'Pro',
            'monthly_price' => 9.99,
            'annual_price' => 95.90,
            'stripe_monthly_price_id' => 'price_pro_monthly',
            'stripe_annual_price_id' => 'price_pro_annual',
            'features' => ['Up to 5 Business Listings', 'Priority Search Placement', 'Featured in Search Results with a Featured Badge', 'Custom Page Builder', 'Virtual Business Card with QR Code', '30-Day Business Analytics', 'All Standard Features'],
            'priority' => 2,
        ],
    ];

    /**
     * Determine if a listing has an active subscription.
     */
    public static function hasActiveSubscription(?Business $listing): bool
    {
        if (! $listing) {
            return false;
        }

        $tier = strtolower($listing->subscription_tier ?? self::TIER_FREE);
        if ($tier === self::TIER_FREE) {
            return false;
        }

        $status = strtolower($listing->subscription_status ?? 'active');

        if (in_array($status, ['active', 'trialing'], true)) {
            return true;
        }

        if ($listing->subscription_ends_at && Carbon::parse($listing->subscription_ends_at)->isFuture()) {
            return true;
        }

        return false;
    }

    /**
     * Get the effective tier of a listing (returns 'free' if subscription is inactive).
     */
    public static function getEffectiveTier(?Business $listing): string
    {
        if (! $listing || ! $listing->is_verified) {
            return self::TIER_FREE;
        }

        $rawTier = strtolower($listing->subscription_tier ?? self::TIER_FREE);

        if ($rawTier === 'featured') {
            $rawTier = self::TIER_PRO;
        } elseif ($rawTier === 'basic') {
            $rawTier = self::TIER_STANDARD;
        }

        $effectiveTier = isset(self::TIERS[$rawTier]) ? $rawTier : self::TIER_FREE;

        if (! self::hasActiveSubscription($listing)) {
            $effectiveTier = self::TIER_FREE;
        }

        return self::higherTier($effectiveTier, self::complimentaryTier($listing->user));
    }

    /**
     * Check if a listing has access to logo upload/display.
     */
    public static function canAccessLogo(?Business $listing): bool
    {
        return $listing !== null;
    }

    /**
     * Check if a listing has access to custom URL link.
     */
    public static function canAccessCustomUrl(?Business $listing): bool
    {
        return self::hasStandardFeatures($listing);
    }

    /**
     * Check if a listing can display and manage social media links.
     */
    public static function canAccessSocialLinks(?Business $listing): bool
    {
        return self::hasStandardFeatures($listing);
    }

    public static function canAccessCommunityPerks(?Business $listing): bool
    {
        return self::hasStandardFeatures($listing);
    }

    /**
     * Check if a listing has access to business description.
     */
    public static function canAccessDescription(?Business $listing): bool
    {
        return self::hasStandardFeatures($listing);
    }

    public static function canAccessFoodPhotos(?Business $listing): bool
    {
        return $listing?->category === 'Dining & Food' && self::hasStandardFeatures($listing);
    }

    public static function canAccessCustomPage(?Business $listing): bool
    {
        return self::getEffectiveTier($listing) === self::TIER_PRO;
    }

    public static function canAccessVCard(?Business $listing): bool
    {
        return self::getEffectiveTier($listing) === self::TIER_PRO;
    }

    public static function canAccessAnalytics(?Business $listing): bool
    {
        return $listing !== null
            && $listing->is_claimed
            && $listing->is_verified
            && $listing->user !== null
            && self::getOwnerTier($listing->user) === self::TIER_PRO;
    }

    private static function hasStandardFeatures(?Business $listing): bool
    {
        if (! $listing || ! $listing->is_verified) {
            return false;
        }

        if (in_array(self::getEffectiveTier($listing), [self::TIER_STANDARD, self::TIER_PRO], true)) {
            return true;
        }

        if (! $listing->exists) {
            return false;
        }

        $listing->loadMissing('user.businesses');

        return $listing->user?->businesses->contains(
            fn (Business $business): bool => self::getEffectiveTier($business) === self::TIER_PRO
        ) ?? false;
    }

    /**
     * Check if a listing has priority search placement.
     */
    public static function canAccessPrioritySearch(?Business $listing): bool
    {
        $tier = self::getEffectiveTier($listing);

        return $tier === self::TIER_PRO;
    }

    /**
     * Generic feature verification helper.
     */
    public static function verifyFeature(?Business $listing, string $feature, ?User $user = null): bool
    {
        // Admins have full access to all features
        if ($user instanceof User && $user->is_admin) {
            return true;
        }

        return match ($feature) {
            'logo', 'image' => self::canAccessLogo($listing),
            'custom_url', 'website', 'custom_link' => self::canAccessCustomUrl($listing),
            'social_links' => self::canAccessSocialLinks($listing),
            'community_perks' => self::canAccessCommunityPerks($listing),
            'description' => self::canAccessDescription($listing),
            'food_photos' => self::canAccessFoodPhotos($listing),
            'custom_page' => self::canAccessCustomPage($listing),
            'vcard', 'v_card' => self::canAccessVCard($listing),
            'analytics' => self::canAccessAnalytics($listing),
            'priority_search', 'priority' => self::canAccessPrioritySearch($listing),
            default => false,
        };
    }

    /**
     * The owner's plan is the highest effective tier across their listings.
     */
    public static function getOwnerTier(User $user): string
    {
        $complimentaryTier = self::complimentaryTier($user);
        $business = self::getOwnerPlanBusiness($user);

        if ($business) {
            return self::higherTier(self::getEffectiveTier($business), $complimentaryTier);
        }

        return self::ownerHasVerifiedBusiness($user)
            ? self::higherTier(self::pendingTier($user) ?? self::TIER_FREE, $complimentaryTier)
            : $complimentaryTier;
    }

    public static function ownerHasVerifiedBusiness(User $user): bool
    {
        return $user->businesses()->where('is_verified', true)->exists();
    }

    public static function canPurchasePaidPlan(User $user, ?Business $business = null): bool
    {
        return $business
            ? $business->user_id === $user->getKey() && $business->is_verified
            : self::ownerHasVerifiedBusiness($user);
    }

    /**
     * A paid plan the user bought before creating a listing, if any.
     */
    public static function pendingTier(User $user): ?string
    {
        if (! self::ownerHasVerifiedBusiness($user)) {
            return null;
        }

        $tier = $user->pending_plan_tier;

        if (blank($user->pending_stripe_session_id) || ! isset(self::TIERS[$tier])) {
            return null;
        }

        // A downgraded pending plan lapses once the period already paid for is over.
        $ends = $user->pending_plan_ends_at;

        return $ends && $ends->isPast() ? null : $tier;
    }

    /**
     * The listing that determines the owner's plan (highest effective paid tier), if any.
     */
    public static function getOwnerPlanBusiness(User $user): ?Business
    {
        $rank = [self::TIER_FREE => 0, self::TIER_STANDARD => 1, self::TIER_PRO => 2];
        $best = null;
        $bestRank = 0;

        foreach ($user->businesses()->get() as $business) {
            $tierRank = $rank[self::getEffectiveTier($business)] ?? 0;

            if ($tierRank > $bestRank) {
                $best = $business;
                $bestRank = $tierRank;
            }
        }

        return $best;
    }

    /**
     * Whether a paid plan has been cancelled and is only running until its period ends.
     */
    public static function isEnding(Business $listing): bool
    {
        return strtolower((string) $listing->subscription_status) === 'canceled'
            && self::hasActiveSubscription($listing);
    }

    /**
     * Maximum number of listings the user may own (null = unlimited).
     */
    public static function businessLimit(User $user): ?int
    {
        // Admins have unlimited listings
        if ($user->is_admin) {
            return null;
        }

        return self::BUSINESS_LIMITS[self::getOwnerTier($user)] ?? 1;
    }

    public static function canAddBusiness(User $user): bool
    {
        $limit = self::businessLimit($user);

        return $limit === null || $user->businesses()->count() < $limit;
    }

    public static function complimentaryTier(?User $user): string
    {
        $tier = strtolower((string) $user?->complimentary_plan_tier);

        return in_array($tier, [self::TIER_STANDARD, self::TIER_PRO], true)
            ? $tier
            : self::TIER_FREE;
    }

    private static function higherTier(string $first, string $second): string
    {
        $priority = [
            self::TIER_FREE => 0,
            self::TIER_STANDARD => 1,
            self::TIER_PRO => 2,
        ];

        return ($priority[$second] ?? 0) > ($priority[$first] ?? 0) ? $second : $first;
    }
}
