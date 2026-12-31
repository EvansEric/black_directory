<?php

use App\Models\Business;
use App\Rules\YouTubeUrl;
use App\Services\BusinessDescription;
use App\Services\Geocoder;
use App\Services\QrCodeGenerator;
use App\Services\Recaptcha;
use App\Services\SubscriptionGating;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $category = 'Dining & Food';

    public string $city = '';

    public string $state = '';

    public string $address = '';

    public string $addressUnit = '';

    public string $zip = '';

    public string $phone = '';

    public string $website = '';

    public string $facebookUrl = '';

    public string $instagramUrl = '';

    public string $xUrl = '';

    public string $tiktokUrl = '';

    public string $customSlug = '';

    public string $tags = '';

    public string $perkTitle = '';

    public string $perkDescription = '';

    public string $freeParking = '';

    public array $insuranceTypes = [];

    public $image;

    /** @var list<UploadedFile> */
    public array $foodPhotos = [];

    /** @var list<string> */
    public array $existingFoodPhotos = [];

    /** @var list<string> */
    public array $youtubeVideos = ['', '', ''];

    public string $description = '';

    public ?float $latitude = null;

    public ?float $longitude = null;

    public ?int $editingBusinessId = null;

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(Business::CATEGORIES)],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'size:2', 'alpha'],
            'address' => ['required', 'string', 'max:255'],
            'addressUnit' => ['nullable', 'string', 'max:100'],
            'zip' => ['required', 'string', 'regex:/^\d{5}(?:-\d{4})?$/'],
            'phone' => ['nullable', 'string', 'regex:/^\(\d{3}\)\d{3}-\d{4}$/'],
            'website' => ['nullable', 'url', 'starts_with:http://,https://', 'max:255'],
            'facebookUrl' => ['nullable', 'url', 'starts_with:http://,https://', 'max:255'],
            'instagramUrl' => ['nullable', 'url', 'starts_with:http://,https://', 'max:255'],
            'xUrl' => ['nullable', 'url', 'starts_with:http://,https://', 'max:255'],
            'tiktokUrl' => ['nullable', 'url', 'starts_with:http://,https://', 'max:255'],
            'customSlug' => [
                ...($this->canEditWebsite()
                    ? ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('businesses', 'custom_slug')->ignore($this->editingBusinessId)]
                    : ['nullable']),
            ],
            'tags' => ['nullable', 'string', 'max:1000'],
            'perkTitle' => ['nullable', 'string', 'max:255', 'required_with:perkDescription'],
            'perkDescription' => ['nullable', 'string', 'max:2000'],
            'freeParking' => ['nullable', 'in:0,1'],
            'insuranceTypes' => ['array'],
            'insuranceTypes.*' => ['string', Rule::in(array_keys(Business::INSURANCE_TYPES))],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'foodPhotos' => ['array', 'max:6'],
            'foodPhotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'existingFoodPhotos' => ['array', 'max:6'],
            'existingFoodPhotos.*' => ['required', 'string', 'max:500'],
            'youtubeVideos' => ['array', 'max:3'],
            'youtubeVideos.*' => ['nullable', 'string', 'max:500', new YouTubeUrl(app(\App\Services\YouTubeVideo::class))],
            'description' => ['required', 'string', 'max:2000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ];
    }

    public function save(string $recaptchaToken = ''): void
    {
        if (! Auth::check()) {
            $this->dispatch('open-auth-modal');

            return;
        }

        app(Recaptcha::class)->verifyOrFail(
            $recaptchaToken,
            $this->editingBusinessId ? 'business_edit' : 'business_create',
            request()
        );

        if ($this->editingBusinessId) {
            abort_unless(
                Auth::user()->is_admin || Auth::user()->is_super_admin || Auth::id() === Business::query()->findOrFail($this->editingBusinessId)->user_id,
                403,
                'You are not authorized to edit this business.'
            );
        }

        if (! $this->editingBusinessId && ! SubscriptionGating::canAddBusiness(Auth::user())) {
            $this->addError('name', $this->limitMessage());

            return;
        }

        $this->phone = $this->formattedPhone($this->phone);
        $data = $this->validate();
        unset($data['latitude'], $data['longitude']);
        unset($data['foodPhotos']);
        unset($data['existingFoodPhotos']);
        $data['youtube_videos'] = collect($data['youtubeVideos'])
            ->map(fn (string $url): string => trim($url))
            ->filter()
            ->unique()
            ->take(3)
            ->values()
            ->all();
        unset($data['youtubeVideos']);

        if ($this->canEditFoodPhotos()
            && count($this->existingFoodPhotos) + count($this->foodPhotos) > 6) {
            $this->addError('foodPhotos', 'A listing can contain no more than 6 food photos.');

            return;
        }
        $data['state'] = strtoupper($data['state']);
        $data['address_unit'] = filled($data['addressUnit'] ?? null) ? trim($data['addressUnit']) : null;
        unset($data['addressUnit']);
        $data['custom_slug'] = filled($data['customSlug'] ?? null) ? strtolower(trim($data['customSlug'])) : null;
        unset($data['customSlug']);
        foreach ([
            'facebookUrl' => 'facebook_url',
            'instagramUrl' => 'instagram_url',
            'xUrl' => 'x_url',
            'tiktokUrl' => 'tiktok_url',
        ] as $property => $column) {
            $data[$column] = filled($data[$property] ?? null) ? trim($data[$property]) : null;
            unset($data[$property]);
        }
        // Parking only applies to food businesses; blank means not specified.
        $data['free_parking'] = ($data['category'] === 'Dining & Food' && $data['freeParking'] !== null && $data['freeParking'] !== '')
            ? $data['freeParking'] === '1'
            : null;
        unset($data['freeParking']);
        // Insurance types only apply to Insurance listings.
        $data['insurance_types'] = $data['category'] === 'Insurance'
            ? array_values(array_unique($data['insuranceTypes']))
            : null;
        unset($data['insuranceTypes']);
        $data['location'] = trim($data['city']).', '.$data['state'];
        $data['tags'] = collect(explode(',', $data['tags'] ?? ''))
            ->map(fn (string $tag): string => trim($tag))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $existingBusiness = $this->editingBusinessId
            ? Business::query()->findOrFail($this->editingBusinessId)
            : null;

        if ($this->canEditPerk()) {
            $data['perk_title'] = filled($data['perkTitle']) ? trim($data['perkTitle']) : null;
            $data['perk_description'] = filled($data['perkDescription']) ? trim($data['perkDescription']) : null;
        }
        unset($data['perkTitle'], $data['perkDescription']);

        // Custom links are a Standard-tier feature.
        if (! $this->canEditWebsite()) {
            $data['website'] = $existingBusiness?->website;
            $data['custom_slug'] = $existingBusiness?->custom_slug;
        }

        if (! $this->canEditSocialLinks()) {
            foreach (['facebook_url', 'instagram_url', 'x_url', 'tiktok_url'] as $column) {
                $data[$column] = $existingBusiness?->{$column};
            }
        }

        $data = [...$data, ...$this->coordinatesFor($data, $existingBusiness)];

        if (! $this->canEditFoodPhotos()) {
            $this->foodPhotos = [];
            $this->existingFoodPhotos = $existingBusiness
                ? ($existingBusiness->food_photos ?? [])
                : [];
        }

        if ($existingBusiness && ! $this->canEditRichDescription() && $existingBusiness->has_rich_description
            && $data['description'] === app(BusinessDescription::class)->plainText($existingBusiness)) {
            $data['description'] = $existingBusiness->description;
        }

        $data['has_rich_description'] = $existingBusiness && $data['description'] === $existingBusiness->description
            ? $existingBusiness->has_rich_description
            : $this->canEditRichDescription();

        if ($this->editingBusinessId) {
            $business = $existingBusiness;

            if (! Auth::user()->is_admin && ! Auth::user()->is_super_admin && Auth::id() !== $business->user_id) {
                abort(403, 'You are not authorized to edit this business.');
            }

            $storedPhotos = is_array($business->food_photos) ? $business->food_photos : [];
            abort_unless(array_diff($this->existingFoodPhotos, $storedPhotos) === [], 403);

            unset($data['image']);

            if ($this->image) {
                $imagePath = $this->storeBusinessImage();
                $previousImage = $business->image;
                $data['image'] = $imagePath;
            }

            $business->update($data);

            if (isset($previousImage) && $previousImage !== $business->image) {
                $business->deleteImageIfUnused($previousImage);
            }

            if ($this->canEditFoodPhotos()) {
                $storedPhotos = $business->food_photos ?? [];
                $newPhotos = collect($this->foodPhotos)
                    ->take(6 - count($this->existingFoodPhotos))
                    ->map(fn ($photo) => $photo->store('businesses/food', 'public'))
                    ->all();
                $nextPhotos = [...$this->existingFoodPhotos, ...$newPhotos];
                $removedPhotos = array_values(array_diff($storedPhotos, $nextPhotos));

                $business->update(['food_photos' => $nextPhotos]);

                if ($removedPhotos !== []) {
                    Storage::disk('public')->delete($removedPhotos);
                }
            }
        } else {
            $imagePath = null;
            if ($this->image) {
                $imagePath = $this->storeBusinessImage();
            }

            $business = Business::create([
                ...$data,
                'image' => $imagePath,
                'user_id' => Auth::id(),
                'is_claimed' => ! (Auth::user()->is_admin || Auth::user()->is_super_admin),
                'rating' => 5.0,
                'reviews_count' => 0,
                'featured' => true,
                'subscription_tier' => SubscriptionGating::TIER_FREE,
                'subscription_status' => 'active',
                'billing_cycle' => null,
                'subscription_ends_at' => null,
            ]);
        }

        $this->resetForm();
        $this->dispatch('business-updated');
        $this->dispatch('business-saved');
    }

    private function storeBusinessImage(): string
    {
        $path = $this->image->hashName('businesses');
        $stream = $this->image->readStream();

        if ($stream === false) {
            throw new \RuntimeException('Unable to store the business image.');
        }

        try {
            $disk = config('filesystems.business_image_disk');
            $options = config("filesystems.disks.{$disk}.driver") === 's3'
                ? ['before_upload' => static function (\Aws\CommandInterface $command): void {
                    unset($command['ACL']);
                }]
                : [];

            if (! Storage::disk($disk)->put($path, $stream, $options)) {
                throw new \RuntimeException('Unable to store the business image.');
            }
        } finally {
            fclose($stream);
        }

        return $path;
    }

    #[On('open-add-modal')]
    public function startCreate(): void
    {
        $this->resetForm();
    }

    #[On('edit-business')]
    public function editBusiness(int $businessId): void
    {
        if (! Auth::check()) {
            abort(403, 'You must be signed in to edit a business.');
        }

        $business = Business::query()->findOrFail($businessId);

        if (! Auth::user()->is_admin && ! Auth::user()->is_super_admin && Auth::id() !== $business->user_id) {
            abort(403, 'You are not authorized to edit this business.');
        }

        $this->editingBusinessId = $business->id;
        $this->name = $business->name;
        $this->category = $business->category;
        [$fallbackCity, $fallbackState] = array_pad(array_map('trim', explode(',', (string) $business->location, 2)), 2, '');
        $this->city = $business->city ?? $fallbackCity;
        $this->state = $business->state ?? strtoupper(substr($fallbackState, 0, 2));
        $this->address = $business->address ?? '';
        $this->addressUnit = $business->address_unit ?? '';
        $this->zip = $business->zip ?? '';
        $this->phone = $business->phone ?? '';
        $this->website = $business->website ?? '';
        $this->facebookUrl = $business->facebook_url ?? '';
        $this->instagramUrl = $business->instagram_url ?? '';
        $this->xUrl = $business->x_url ?? '';
        $this->tiktokUrl = $business->tiktok_url ?? '';
        $this->customSlug = $business->custom_slug ?? '';
        $this->tags = implode(', ', $business->tags ?? []);
        $this->perkTitle = $business->perk_title ?? '';
        $this->perkDescription = $business->perk_description ?? '';
        $this->freeParking = $business->free_parking === null ? '' : ($business->free_parking ? '1' : '0');
        $this->insuranceTypes = $business->insurance_types ?? [];
        $this->image = null;
        $this->foodPhotos = [];
        $this->existingFoodPhotos = $business->food_photos ?? [];
        $this->youtubeVideos = [
            ...array_slice($business->youtube_videos ?? [], 0, 3),
            ...array_fill(0, max(0, 3 - count($business->youtube_videos ?? [])), ''),
        ];
        $this->description = $business->has_rich_description && ! SubscriptionGating::canAccessDescription($business)
            ? app(BusinessDescription::class)->plainText($business)
            : $business->description;
        $this->latitude = $business->latitude;
        $this->longitude = $business->longitude;
        $this->resetValidation();
    }

    public function setAddressFromAutocomplete(
        string $address,
        string $city,
        string $state,
        string $zip,
        ?float $latitude = null,
        ?float $longitude = null,
    ): void {
        $this->address = mb_substr(trim($address), 0, 255);
        $this->city = mb_substr(trim($city), 0, 100);
        $this->state = strtoupper(mb_substr(trim($state), 0, 2));
        $this->zip = mb_substr(trim($zip), 0, 20);
        $this->latitude = $latitude !== null && $latitude >= -90 && $latitude <= 90 ? $latitude : null;
        $this->longitude = $longitude !== null && $longitude >= -180 && $longitude <= 180 ? $longitude : null;
        $this->resetValidation(['address', 'city', 'state', 'zip']);
    }

    private function formattedPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) !== 10) {
            return trim($phone);
        }

        return sprintf('(%s)%s-%s', substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6));
    }

    public function clearAddressCoordinates(): void
    {
        $this->latitude = null;
        $this->longitude = null;
    }

    private function resetForm(): void
    {
        $this->reset(['name', 'city', 'state', 'address', 'addressUnit', 'zip', 'phone', 'website', 'facebookUrl', 'instagramUrl', 'xUrl', 'tiktokUrl', 'customSlug', 'tags', 'perkTitle', 'perkDescription', 'freeParking', 'insuranceTypes', 'image', 'foodPhotos', 'existingFoodPhotos', 'description', 'latitude', 'longitude', 'editingBusinessId']);
        $this->youtubeVideos = ['', '', ''];
        $this->category = 'Dining & Food';
        $this->resetValidation();
    }

    /**
     * Distance search needs coordinates; look them up when the address is new or changed.
     *
     * @param  array<string, mixed>  $data
     * @return array{latitude?: float|null, longitude?: float|null}
     */
    private function coordinatesFor(array $data, ?Business $existing): array
    {
        $unchanged = $existing
            && $existing->latitude !== null
            && collect(['address', 'city', 'state', 'zip'])->every(
                fn (string $field): bool => (string) $existing->{$field} === (string) ($data[$field] ?? '')
            );

        if ($unchanged) {
            return [];
        }

        if ($this->latitude !== null && $this->longitude !== null) {
            return ['latitude' => $this->latitude, 'longitude' => $this->longitude];
        }

        $found = app(Geocoder::class)->geocodeListingAddress(
            $data['address'] ?? null,
            $data['city'],
            $data['state'],
            $data['zip'] ?? null,
        );

        return $found ?? ['latitude' => null, 'longitude' => null];
    }

    /** QR code for the custom link when set (it forwards to the website), else the website itself. */
    public function qrCodeSvg(): ?string
    {
        if (! $this->canEditWebsite() || ! filled($this->website)) {
            return null;
        }

        $slug = strtolower(trim($this->customSlug));
        $target = preg_match('/^[a-z0-9-]+$/', $slug) ? route('business.link', $slug) : trim($this->website);

        return app(QrCodeGenerator::class)->svg($target);
    }

    public function descriptionPreview(): string
    {
        return app(BusinessDescription::class)->format($this->description);
    }

    public function canEditWebsite(): bool
    {
        $user = Auth::user();

        if ($user?->is_admin) {
            return true;
        }

        $business = $this->currentBusiness();

        if ($business || ! $user) {
            return SubscriptionGating::canAccessCustomUrl($business);
        }

        return false;
    }

    public function canEditSocialLinks(): bool
    {
        $user = Auth::user();

        if ($user?->is_admin) {
            return true;
        }

        $business = $this->currentBusiness();

        if ($business || ! $user) {
            return SubscriptionGating::canAccessSocialLinks($business);
        }

        return false;
    }

    public function canEditPerk(): bool
    {
        $user = Auth::user();

        return (bool) ($user?->is_admin || $user?->is_super_admin)
            || SubscriptionGating::canAccessCommunityPerks($this->currentBusiness());
    }

    public function limitMessage(): string
    {
        $user = Auth::user();

        if (! SubscriptionGating::ownerHasVerifiedBusiness($user)) {
            return 'Your listing must be verified before you can choose a paid plan.';
        }

        $limit = SubscriptionGating::businessLimit($user);
        $tier = SubscriptionGating::getOwnerTier($user);
        $plan = SubscriptionGating::TIERS[$tier]['name'];
        $noun = $limit === 1 ? 'listing' : 'listings';
        $upgrade = match ($tier) {
            SubscriptionGating::TIER_FREE => 'Standard adds features to your existing listing, but still allows only 1 listing.',
            SubscriptionGating::TIER_STANDARD => 'Upgrade to Pro to list up to 5 businesses.',
            default => 'Pro is the highest available plan.',
        };

        return "Your {$plan} plan allows only {$limit} business {$noun}. {$upgrade}";
    }

    public function atBusinessLimit(): bool
    {
        $user = Auth::user();

        // Admins have no limit
        if ($user?->is_admin) {
            return false;
        }

        return ! $this->editingBusinessId
            && $user
            && ! SubscriptionGating::canAddBusiness($user);
    }

    public function canAccessPaidPlans(): bool
    {
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        $business = $this->currentBusiness();

        return $business
            ? SubscriptionGating::canPurchasePaidPlan($user, $business)
            : SubscriptionGating::canPurchasePaidPlan($user);
    }

    public function canEditFoodPhotos(): bool
    {
        $user = Auth::user();
        $business = $this->currentBusiness();

        if (! $business || $this->category !== 'Dining & Food') {
            return false;
        }

        return ($user?->is_admin || $user?->is_super_admin) || $business->canAccessFoodPhotos();
    }

    public function removeFoodPhoto(int $index): void
    {
        abort_unless($this->canEditFoodPhotos(), 403);

        unset($this->existingFoodPhotos[$index]);
        $this->existingFoodPhotos = array_values($this->existingFoodPhotos);
    }

    public function canEditRichDescription(): bool
    {
        $user = Auth::user();

        if ($user?->is_admin || $user?->is_super_admin) {
            return true;
        }

        $business = $this->currentBusiness();

        return $business
            ? SubscriptionGating::canAccessDescription($business)
            : false;
    }

    private function currentBusiness(): ?Business
    {
        return $this->editingBusinessId ? Business::find($this->editingBusinessId) : null;
    }
}; ?>

<div
    x-data="{ open: false }"
    x-on:open-add-modal.window="open = true"
    x-on:edit-business.window="open = true"
    x-on:business-saved.window="open = false; window.toastr.show('Business listing saved.')"
    x-show="open"
    x-transition:enter="transition ease-out duration-300"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-200"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm overflow-y-auto"
    style="display: none;"
    @keydown.escape.window="open = false"
>
    <div class="flex min-h-full items-center justify-center p-4">
    <div @click.away="open = false" class="bg-white rounded-3xl max-w-xl w-full p-6 sm:p-8 shadow-2xl relative">
        <button @click="open = false" class="absolute top-6 right-6 text-slate-400 hover:text-slate-600">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>

        <div class="mb-6">
            <h3 class="font-serif text-2xl font-bold text-slate-900">{{ $editingBusinessId ? 'Edit Your Business' : 'List Your Business' }}</h3>
            <p class="text-slate-500 text-xs mt-1">{{ $editingBusinessId ? 'Keep your listing details current for customers.' : 'Join the directory and connect with customers in your neighborhood.' }}</p>
        </div>

        <form x-data="recaptchaForm" @submit.prevent="submit('save', @js($editingBusinessId ? 'business_edit' : 'business_create'))" class="space-y-4" novalidate>
            <x-recaptcha-field :action="$editingBusinessId ? 'business_edit' : 'business_create'" />
            @if ($this->atBusinessLimit())
                @php
                    $isFreePlan = SubscriptionGating::getOwnerTier(Auth::user()) === SubscriptionGating::TIER_FREE;
                    $existingBusinessId = Auth::user()->businesses()->value('id');
                @endphp
                <div class="flex items-start gap-3 rounded-xl border-2 border-amber-400 bg-amber-50 px-4 py-3 text-amber-900" role="alert" data-form-locked>
                    <i class="fa-solid fa-lock mt-0.5 text-lg text-amber-600"></i>
                    <div class="text-xs">
                        <p class="text-sm font-bold">This form is locked</p>
                        <p class="mt-0.5" data-business-limit>{{ $this->limitMessage() }}</p>
                        @if ($isFreePlan)
                            <button type="button" wire:click="editBusiness({{ $existingBusinessId }})"
                                    class="mt-2 rounded-lg bg-slate-900 px-3 py-1.5 font-bold text-white shadow hover:bg-slate-700">
                                Edit existing listing
                            </button>
                            @if ($this->canAccessPaidPlans())
                                <button type="button"
                                        @click="open = false; $dispatch('open-subscription-modal', { tier: 'standard', businessId: {{ $existingBusinessId }} })"
                                        class="mt-2 rounded-lg bg-amber-600 px-3 py-1.5 font-bold text-white shadow hover:bg-amber-500">
                                    <i class="fa-solid fa-bolt mr-1"></i> Upgrade to Standard for more features
                                </button>
                            @endif
                        @else
                            @if ($this->canAccessPaidPlans())
                                <button type="button" x-data
                                        @click="$dispatch('open-subscription-modal', { tier: 'pro', businessId: {{ $existingBusinessId ?? 'null' }} })"
                                        class="mt-2 rounded-lg bg-amber-600 px-3 py-1.5 font-bold text-white shadow hover:bg-amber-500">
                                    <i class="fa-solid fa-bolt mr-1"></i> Upgrade to Pro to unlock
                                </button>
                            @endif
                        @endif
                    </div>
                </div>
            @endif

            {{-- A disabled fieldset locks every input inside it until the owner upgrades. --}}
            <div class="relative">
            @if ($this->atBusinessLimit())
                <div class="absolute inset-0 z-10 flex cursor-not-allowed items-start justify-center rounded-xl bg-slate-200/40 pt-16" data-form-lock-overlay>
                    <span class="inline-flex items-center gap-2 rounded-full bg-slate-900 px-4 py-2 text-xs font-bold text-white shadow-lg">
                        <i class="fa-solid fa-lock"></i> {{ $isFreePlan ? 'Listing limit reached' : 'Locked until you upgrade to Pro' }}
                    </span>
                </div>
            @endif
            <fieldset @disabled($this->atBusinessLimit()) data-form-fields class="m-0 min-w-0 space-y-4 border-0 p-0 transition-opacity disabled:cursor-not-allowed disabled:opacity-40 disabled:grayscale">
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Business Name *</label>
                <input type="text" wire:model="name" placeholder="e.g. Harmony Organic Cafe"
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                @error('name') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Category *</label>
                    <select wire:model="category" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                        @foreach (\App\Models\Business::CATEGORIES as $businessCategory)
                            <option value="{{ $businessCategory }}">{{ $businessCategory }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div class="col-span-2">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">City *</label>
                        <input type="text" wire:model="city" placeholder="e.g. Atlanta"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                        @error('city') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">State *</label>
                        <select wire:model="state"
                                class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                            <option value="">--</option>
                            @foreach (array_keys(config('us-states')) as $abbr)
                                <option value="{{ $abbr }}">{{ $abbr }}</option>
                            @endforeach
                        </select>
                        @error('state') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <div
                x-data="addressAutocomplete"
                data-address-autocomplete
                data-autocomplete-url="{{ route('places.autocomplete') }}"
                data-details-url="{{ route('places.show', ['place' => '__PLACE__']) }}"
                class="relative"
            >
                <label for="business-address" class="block text-xs font-semibold text-slate-700 mb-1">Street Address *</label>
                <input id="business-address" x-ref="address" type="text" wire:model="address" placeholder="Start typing a street address"
                       autocomplete="address-line1" aria-describedby="address-autocomplete-help"
                       @input="search($event.target.value)"
                       @keydown.down.prevent="move(1)"
                       @keydown.up.prevent="move(-1)"
                       @keydown.enter.prevent="chooseActive()"
                       @keydown.escape.prevent="close()"
                       @blur="closeAfterDelay()"
                       required
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                <p id="address-autocomplete-help" class="mt-1 text-xs text-slate-500">Select a suggested address to fill in the location details.</p>
                <div
                    x-show="open"
                    x-cloak
                    class="absolute z-1100 mt-1 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl"
                    role="listbox"
                >
                    <template x-for="(suggestion, index) in suggestions" :key="suggestion.place_id">
                        <button
                            type="button"
                            @mousedown.prevent
                            @click="select(suggestion)"
                            :class="index === activeIndex ? 'bg-amber-50' : 'bg-white'"
                            class="block w-full border-b border-slate-100 px-3.5 py-2.5 text-left text-sm last:border-b-0 hover:bg-amber-50"
                            role="option"
                            :aria-selected="index === activeIndex"
                        >
                            <span class="block font-semibold text-slate-800" x-text="suggestion.main_text || suggestion.description"></span>
                            <span class="block text-xs text-slate-500" x-text="suggestion.secondary_text"></span>
                        </button>
                    </template>
                    <p x-show="loading" class="px-3.5 py-3 text-xs text-slate-500">Searching addresses...</p>
                    <p x-show="error" class="px-3.5 py-3 text-xs font-semibold text-red-600" x-text="error" role="alert"></p>
                    <p x-show="!loading && !error && suggestions.length === 0" class="px-3.5 py-3 text-xs text-slate-500">No addresses found.</p>
                    <p class="border-t border-slate-100 px-3.5 py-2 text-right text-[10px] font-semibold text-slate-400">Powered by Google</p>
                </div>
                @error('address') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="business-address-unit" class="block text-xs font-semibold text-slate-700 mb-1">Suite or Apartment (optional)</label>
                <input id="business-address-unit" type="text" wire:model="addressUnit" autocomplete="address-line2" maxlength="100" placeholder="e.g. Suite 200 or Apt 3"
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                @error('addressUnit') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">ZIP Code *</label>
                    <input type="text" wire:model="zip" placeholder="e.g. 30303" required inputmode="numeric" maxlength="10" autocomplete="postal-code"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                    @error('zip') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Phone Number</label>
                    <input
                        type="tel"
                        wire:model.defer="phone"
                        x-data="{
                            placeholder: '(555)555-5555',
                            format(value) {
                                const digits = value.replace(/\D/g, '').replace(/^1(?=\d{10}$)/, '').slice(0, 10);

                                if (digits.length <= 3) return digits.length ? `(${digits}` : '';
                                if (digits.length <= 6) return `(${digits.slice(0, 3)})${digits.slice(3)}`;

                                return `(${digits.slice(0, 3)})${digits.slice(3, 6)}-${digits.slice(6)}`;
                            }
                        }"
                        x-bind:placeholder="placeholder"
                        x-on:focus="$wire.phone = format($wire.phone); $event.target.value = $wire.phone; placeholder = ''"
                        x-on:input="$event.target.value = $wire.phone = format($event.target.value)"
                        autocomplete="tel"
                        inputmode="tel"
                        maxlength="14"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm placeholder:transition-colors focus:placeholder:text-transparent focus:ring-2 focus:ring-amber-500 focus:outline-none">
                    @error('phone') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Website URL</label>
                @if ($this->canEditWebsite())
                    <input type="url" wire:model.blur="website" placeholder="https://example.com"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                    @error('website') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror

                    <label class="block text-xs font-semibold text-slate-700 mt-3 mb-1">Custom link (optional)</label>
                    <div class="flex items-center rounded-xl border border-slate-200 text-sm focus-within:ring-2 focus-within:ring-amber-500">
                        <span class="pl-3.5 pr-1 text-slate-400 whitespace-nowrap">{{ rtrim(url('/b'), '/') }}/</span>
                        <input type="text" wire:model.blur="customSlug" placeholder="my-business" maxlength="60"
                               class="w-full py-2.5 pr-3.5 bg-transparent border-0 text-sm focus:outline-none focus:ring-0">
                    </div>
                    <p class="text-xs text-slate-500 mt-1">Visitors see this link, and it forwards to your website. Use lowercase letters, numbers and dashes.</p>
                    @error('customSlug') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror

                    @if ($qr = $this->qrCodeSvg())
                        <div class="mt-3 flex items-center gap-4 rounded-xl border border-slate-200 bg-slate-50 p-3" data-qr-code>
                            <img src="data:image/svg+xml;base64,{{ base64_encode($qr) }}" alt="QR code for your link" class="h-24 w-24 shrink-0 rounded-lg bg-white p-1">
                            <div class="text-xs text-slate-600">
                                <p class="font-semibold text-slate-800">QR code</p>
                                <p class="mt-0.5">Scans straight to your {{ filled($customSlug) ? 'custom link' : 'website' }}. Print it on flyers, signs or menus.</p>
                                <a href="data:image/svg+xml;base64,{{ base64_encode($qr) }}" download="{{ \Illuminate\Support\Str::slug($name ?: 'business') }}-qr.svg" class="mt-1.5 inline-block font-bold text-amber-600 hover:text-amber-500">
                                    <i class="fa-solid fa-download mr-1"></i>Download SVG
                                </a>
                            </div>
                        </div>
                    @endif
                @else
                    <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl border border-dashed border-slate-300 bg-slate-50 text-xs text-slate-500">
                        <span class="flex items-center gap-1.5"><i class="fa-solid fa-lock text-slate-400"></i> Custom link is a Standard-tier feature</span>
                        @if ($this->canAccessPaidPlans())
                            <button type="button" x-data @click="$dispatch('open-subscription-modal', { tier: 'standard', businessId: {{ $editingBusinessId ?? 'null' }} })" class="font-bold text-amber-600 hover:text-amber-500">Upgrade</button>
                        @endif
                    </div>
                @endif
            </div>

            <div>
                <h3 class="mb-1 text-xs font-semibold text-slate-700">Social Media Links</h3>
                @if ($this->canEditSocialLinks())
                    <p class="mb-3 text-xs text-slate-500">Add links to your business profiles. Include the full https:// URL.</p>
                    <div class="space-y-3">
                        <div>
                            <label class="mb-1 block text-xs text-slate-600">Facebook (Meta)</label>
                            <input type="url" wire:model.blur="facebookUrl" placeholder="https://facebook.com/yourbusiness"
                                   class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
                            @error('facebookUrl') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-slate-600">Instagram</label>
                            <input type="url" wire:model.blur="instagramUrl" placeholder="https://instagram.com/yourbusiness"
                                   class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
                            @error('instagramUrl') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-slate-600">X</label>
                            <input type="url" wire:model.blur="xUrl" placeholder="https://x.com/yourbusiness"
                                   class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
                            @error('xUrl') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-slate-600">TikTok</label>
                            <input type="url" wire:model.blur="tiktokUrl" placeholder="https://tiktok.com/@yourbusiness"
                                   class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
                            @error('tiktokUrl') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @else
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-500">
                        <span class="flex items-center gap-1.5"><i class="fa-solid fa-lock text-slate-400"></i> Social media links are a Standard-tier feature</span>
                        @if ($this->canAccessPaidPlans())
                            <button type="button" x-data @click="$dispatch('open-subscription-modal', { tier: 'standard', businessId: {{ $editingBusinessId ?? 'null' }} })" class="font-bold text-amber-600 hover:text-amber-500">Upgrade</button>
                        @endif
                    </div>
                @endif
            </div>

            <div x-data x-show="$wire.category === 'Insurance'" data-insurance-types-field>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Insurance types offered</label>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (\App\Models\Business::INSURANCE_TYPES as $key => $label)
                        <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 text-sm text-slate-700 cursor-pointer hover:border-amber-400">
                            <input type="checkbox" wire:model="insuranceTypes" value="{{ $key }}" class="rounded border-slate-300 text-amber-500 focus:ring-amber-500">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('insuranceTypes.*') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div x-data x-show="$wire.category === 'Dining & Food'" data-free-parking-field>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Free parking</label>
                    <select wire:model="freeParking" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                        <option value="">Not specified</option>
                        <option value="1">Yes, free parking available</option>
                        <option value="0">No free parking</option>
                    </select>
                    @error('freeParking') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Tags</label>
                <input type="text" wire:model="tags" placeholder="e.g. Black-owned, Family-friendly, Local"
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                <p class="text-xs text-slate-500 mt-1">Separate multiple tags with commas.</p>
                @error('tags') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Business Image</label>
                <input type="file" wire:model="image" accept="image/*"
                       class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-sm file:mr-4 file:font-semibold file:bg-amber-50 file:text-amber-700 hover:file:bg-amber-100 focus:outline-none">
                <div wire:loading wire:target="image" class="text-xs text-amber-600 mt-1">Uploading preview...</div>
                @if ($editingBusinessId)
                    <p class="text-xs text-slate-500 mt-1">Choose a new image only to replace the current one.</p>
                @endif
                @error('image') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            @if ($this->canEditPerk())
                <div>
                    <label for="perk-title" class="block text-xs font-semibold text-slate-700 mb-1">Community perk title (optional)</label>
                    <input id="perk-title" type="text" wire:model="perkTitle" maxlength="255" placeholder="10% off when you mention Noir Directory" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    @error('perkTitle') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                    <label for="perk-description" class="mt-3 block text-xs font-semibold text-slate-700 mb-1">Perk details (optional)</label>
                    <textarea id="perk-description" wire:model="perkDescription" maxlength="2000" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                    @error('perkDescription') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>
            @endif
            <div data-youtube-videos-field>
                <label class="block text-xs font-semibold text-slate-700 mb-1">YouTube Videos (optional)</label>
                <p class="mb-3 text-xs text-slate-500">Add up to 3 YouTube video URLs. Watch, Shorts, live, and share links are supported.</p>
                <div class="space-y-2.5">
                    @for ($index = 0; $index < 3; $index++)
                        <div>
                            <label for="youtube-video-{{ $index }}" class="mb-1 block text-xs text-slate-600">Video {{ $index + 1 }}</label>
                            <input
                                id="youtube-video-{{ $index }}"
                                type="url"
                                wire:model.blur="youtubeVideos.{{ $index }}"
                                placeholder="https://www.youtube.com/watch?v=..."
                                maxlength="500"
                                class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500"
                            >
                            @error('youtubeVideos.'.$index) <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>
                    @endfor
                </div>
                @error('youtubeVideos') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <div x-data x-show="$wire.category === 'Dining & Food'" data-food-photos-field>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Food Photos</label>
                @if ($this->canEditFoodPhotos())
                    @if ($existingFoodPhotos)
                        <div class="mb-3 grid grid-cols-3 gap-2">
                            @foreach ($existingFoodPhotos as $index => $photo)
                                <div class="relative aspect-square overflow-hidden rounded-xl bg-slate-100" wire:key="existing-food-photo-{{ $index }}">
                                    <img src="{{ asset('storage/'.$photo) }}" alt="Food photo {{ $index + 1 }}" class="h-full w-full object-cover">
                                    <button type="button" wire:click="removeFoodPhoto({{ $index }})" aria-label="Remove food photo {{ $index + 1 }}"
                                            class="absolute right-1.5 top-1.5 flex h-7 w-7 items-center justify-center rounded-full bg-white/90 text-red-600 shadow">
                                        <i class="fa-solid fa-xmark"></i>
                                    </button>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <input type="file" wire:model="foodPhotos" accept="image/jpeg,image/png,image/webp" multiple
                           class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm file:mr-4 file:font-semibold file:bg-amber-50 file:text-amber-700">
                    <p class="mt-1 text-xs text-slate-500">Upload up to 6 photos total. JPG, PNG or WebP, 4 MB each.</p>
                    <div wire:loading wire:target="foodPhotos" class="mt-1 text-xs text-amber-600">Uploading photos...</div>
                    @error('foodPhotos') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                    @error('foodPhotos.*') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                @else
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-500">
                        <span><i class="fa-solid fa-lock mr-1.5 text-slate-400"></i> Food photo galleries are a Standard feature for Dining &amp; Food listings.</span>
                        @if ($this->canAccessPaidPlans() && $editingBusinessId)
                            <button type="button" @click="$dispatch('open-subscription-modal', { tier: 'standard', businessId: {{ $editingBusinessId }} })" class="shrink-0 font-bold text-amber-600">Upgrade</button>
                        @endif
                    </div>
                @endif
            </div>

            <div x-data="{
                format(prefix, suffix = '') {
                    const input = this.$refs.description;
                    const start = input.selectionStart;
                    const end = input.selectionEnd;
                    const selected = input.value.slice(start, end);
                    input.setRangeText(prefix + selected + suffix, start, end, 'select');
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.focus();
                }
            }">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Business Description *</label>
                @if ($this->canEditRichDescription())
                    <div class="mb-2 flex flex-wrap gap-2" aria-label="Description formatting">
                        <button type="button" @click="format('**', '**')" class="rounded border border-slate-300 px-2 py-1 text-xs font-bold" aria-label="Bold">Bold</button>
                        <button type="button" @click="format('*', '*')" class="rounded border border-slate-300 px-2 py-1 text-xs italic" aria-label="Italic">Italic</button>
                        <button type="button" @click="format('\n\n- ')" class="rounded border border-slate-300 px-2 py-1 text-xs" aria-label="Add bullet list item">Bullet list</button>
                        <button type="button" @click="format('\n\n1. ')" class="rounded border border-slate-300 px-2 py-1 text-xs" aria-label="Add numbered list item">Numbered list</button>
                    </div>
                    <p class="mb-2 text-xs text-slate-500">Select text to format it. Separate paragraphs and lists with a blank line.</p>
                @else
                    <p class="mb-2 text-xs text-slate-500">Plain text. Upgrade to Standard to format your description.</p>
                @endif
                <textarea x-ref="description" wire:model.live.debounce.300ms="description" rows="5" placeholder="Tell customers about your mission, services, or products..."
                          class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none"></textarea>
                @error('description') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                @if ($this->canEditRichDescription() && filled($description))
                    <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <p class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">Preview</p>
                        <div class="rich-description text-sm leading-relaxed text-slate-700" data-description-preview>{!! $this->descriptionPreview() !!}</div>
                    </div>
                @endif
            </div>
            </fieldset>
            </div>

            <div class="pt-2">
                @if ($errors->any())
                    <div class="mb-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">
                        <p class="font-semibold">Please correct the following before saving:</p>
                        <ul class="mt-1 list-inside list-disc">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <button type="submit" @disabled($this->atBusinessLimit())
                        class="w-full py-3 bg-amber-600 hover:bg-amber-500 text-white font-bold rounded-xl text-sm transition shadow-lg shadow-amber-900/20 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:shadow-none"
                        :disabled="recaptchaBusy" wire:loading.attr="disabled" wire:target="save, image, foodPhotos"
                >
                    <span wire:loading.remove wire:target="save, image, foodPhotos">{{ $this->atBusinessLimit() ? ($isFreePlan ? 'Listing limit reached' : 'Upgrade to Pro to add another business') : ($editingBusinessId ? 'Save Changes' : 'Submit Listing') }}</span>
                    <span wire:loading wire:target="save, image, foodPhotos">{{ $editingBusinessId ? 'Saving...' : 'Submitting...' }}</span>
                </button>
            </div>
        </form>
    </div>
    </div>
</div>
