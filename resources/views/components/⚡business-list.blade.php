<?php

use App\Models\Business;
use App\Models\User;
use App\Services\BusinessAnalytics;
use App\Services\BusinessDeletionService;
use App\Services\Geocoder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public function mount(?string $category = null, ?string $location = null): void
    {
        if ($category !== null && in_array($category, ['All', ...Business::CATEGORIES], true)) {
            $this->category = $category;
        }

        if ($location !== null) {
            $this->location = mb_substr(trim($location), 0, 100);
        }
    }

    #[Locked]
    public string $collectionSlug = '';

    #[Locked]
    public string $landingCity = '';

    #[Url]
    public string $search = '';

    #[Url]
    public string $location = '';

    #[Url]
    public string $category = 'All';

    #[Url]
    public string $sortVal = 'featured';

    #[Url]
    public string $parking = 'any';

    #[Url(as: 'miles')]
    public string $distance = 'any';

    // The visitor's position, supplied by the browser; never stored.
    public ?float $userLat = null;

    public ?float $userLng = null;

    /** @var array{south: float, west: float, north: float, east: float}|null */
    #[Locked]
    public ?array $mapBounds = null;

    public const DISTANCES = [5, 10, 25, 50, 100];

    #[Url(as: 'insurance')]
    public string $insuranceType = 'any';

    #[Url(as: 'saved')]
    public bool $savedOnly = false;

    #[Url(as: 'perk')]
    public bool $hasPerk = false;

    #[Url(as: 'video')]
    public bool $hasVideo = false;

    #[Url(as: 'view')]
    public string $displayMode = 'list';

    public array $categories = ['All', ...Business::CATEGORIES];

    #[Computed]
    public function businesses()
    {
        $query = $this->filteredBusinesses()->withCount('reviews')->withAvg('reviews', 'rating');

        if ($this->searchCenter() && in_array($this->sortVal, ['featured', 'nearest'], true)) {
            return $query->orderedByDistance()->paginate(6);
        }

        return $query->orderedByTier($this->sortVal)->paginate(6);
    }

    /** @return Builder<Business> */
    private function filteredBusinesses(): Builder
    {
        $query = Business::query()->with('user.businesses')->publiclyVisible();

        if ($this->collectionSlug !== '') {
            $collection = config('collections')[$this->collectionSlug] ?? null;
            abort_unless(is_array($collection), 404);
            if (isset($collection['category'])) {
                $query->where('category', $collection['category']);
            }
            if (isset($collection['categories'])) {
                $query->whereIn('category', $collection['categories']);
            }
            if (isset($collection['city'])) {
                $query->where(function ($query) use ($collection) {
                    $query->where('city', $collection['city'])
                        ->orWhere(fn ($query) => $query->whereNull('city')->where('location', 'like', $collection['city'].',%'));
                });
            }
            if (isset($collection['neighborhood'])) {
                $term = '%'.$collection['neighborhood'].'%';
                $query->where(fn ($query) => $query->where('address', 'like', $term)->orWhere('location', 'like', $term));
            }
            if (isset($collection['tag'])) {
                $query->whereJsonContains('tags', $collection['tag']);
            }
            if ($collection['verified'] ?? false) {
                $query->where('is_verified', true)->where('is_claimed', true);
            }
        }

        if ($this->hasPerk) {
            $query->withAvailablePerk();
        }

        if ($this->hasVideo) {
            $query->whereJsonLength('youtube_videos', '>', 0);
        }

        if ($this->category !== 'All') {
            $query->where('category', $this->category);
        }

        if ($this->savedOnly && Auth::check()) {
            /** @var User $user */
            $user = Auth::user();
            $query->whereIn('businesses.id', $user->savedBusinesses()->select('businesses.id'));
        }

        if ($this->category === 'Insurance' && array_key_exists($this->insuranceType, Business::INSURANCE_TYPES)) {
            $query->offeringInsurance($this->insuranceType);
        }

        if ($this->category === 'Dining & Food' && in_array($this->parking, ['yes', 'no'], true)) {
            $query->withFreeParking($this->parking === 'yes');
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('category', 'like', $term);
            });
        }

        $center = $this->searchCenter();

        if (trim($this->location) !== '' && ! $this->zipIsCenter()) {
            $raw = trim($this->location);
            $term = '%'.$raw.'%';
            $city = app(Geocoder::class)->cityForZip($raw);
            $states = config('us-states');
            $state = array_key_exists(strtoupper($raw), $states)
                ? strtoupper($raw)
                : array_search(strtolower($raw), array_map('strtolower', $states), true);

            $query->where(function ($q) use ($term, $raw, $city, $state, $states) {
                if ($state !== false) {
                    $q->whereRaw('UPPER(state) = ?', [$state])
                        ->orWhereRaw('LOWER(state) = ?', [strtolower($states[$state])])
                        ->orWhereRaw('UPPER(location) LIKE ?', ['%, '.$state])
                        ->orWhereRaw('LOWER(location) LIKE ?', ['%, '.strtolower($states[$state])]);

                    return;
                }

                $q->where('location', 'like', $term)
                    ->orWhere('city', 'like', $term)
                    ->orWhere('state', 'like', $term)
                    ->orWhere('address', 'like', $term)
                    ->orWhere('address_unit', 'like', $term)
                    ->orWhere('zip', $raw);

                if ($city) {
                    $q->orWhere('location', 'like', '%'.$city.'%');
                }
            });
        }

        if ($center) {
            $query->nearby($center['latitude'], $center['longitude'], $this->radius());
        }

        if ($this->displayMode === 'map' && $this->mapBounds !== null) {
            $bounds = $this->mapBounds;
            $query->whereBetween('businesses.latitude', [$bounds['south'], $bounds['north']])
                ->where(function (Builder $query) use ($bounds): void {
                    if ($bounds['west'] <= $bounds['east']) {
                        $query->whereBetween('businesses.longitude', [$bounds['west'], $bounds['east']]);
                    } else {
                        $query->where('businesses.longitude', '>=', $bounds['west'])
                            ->orWhere('businesses.longitude', '<=', $bounds['east']);
                    }
                });
        }

        return $query;
    }

    /**
     * @return list<array{name: string, category: string, latitude: float, longitude: float, location: string, distance: string|null, profileUrl: string|null}>
     */
    #[Computed]
    public function mapMarkers(): array
    {
        $query = $this->filteredBusinesses()
            ->whereNotNull('businesses.latitude')
            ->whereNotNull('businesses.longitude');

        return $query->orderBy('businesses.id')->limit(251)->get()
            ->map(fn (Business $business): array => [
                'name' => $business->name,
                'category' => $business->category,
                'latitude' => $business->latitude,
                'longitude' => $business->longitude,
                'location' => $business->location,
                'distance' => $business->distance_miles === null
                    ? null
                    : number_format((float) $business->distance_miles, 1).' mi away',
                'profileUrl' => route('businesses.show', $business),
            ])
            ->values()
            ->all();
    }

    public function setMapBounds(float $south, float $west, float $north, float $east): void
    {
        abort_unless(is_finite($south) && is_finite($west) && is_finite($north) && is_finite($east)
            && $south >= -90 && $north <= 90 && $south <= $north
            && $west >= -180 && $west <= 180 && $east >= -180 && $east <= 180, 422);

        $this->mapBounds = compact('south', 'west', 'north', 'east');
        $this->resetPage();
        unset($this->mapMarkers, $this->businesses);
    }

    public function showList(): void
    {
        $this->displayMode = 'list';
    }

    public function showMap(): void
    {
        $this->displayMode = 'map';
    }

    /** A typed zip code is the distance origin when a radius is chosen. */
    private function zipIsCenter(): bool
    {
        return $this->zipCoordinates() !== null;
    }

    /** @return array{latitude: float, longitude: float}|null */
    private function zipCoordinates(): ?array
    {
        $zip = trim($this->location);

        if ($this->radius() === null || ! preg_match('/^\d{5}$/', $zip)) {
            return null;
        }

        return app(Geocoder::class)->coordinatesForZip($zip);
    }

    /** @return array{latitude: float, longitude: float}|null */
    private function searchCenter(): ?array
    {
        if ($zip = $this->zipCoordinates()) {
            return $zip;
        }

        return $this->hasLocation() ? ['latitude' => $this->userLat, 'longitude' => $this->userLng] : null;
    }

    public function hasLocation(): bool
    {
        return $this->userLat !== null && $this->userLng !== null;
    }

    private function radius(): ?int
    {
        return in_array((int) $this->distance, self::DISTANCES, true) ? (int) $this->distance : null;
    }

    /** Called by the browser once the visitor allows location access. */
    public function setLocation(float $lat, float $lng): void
    {
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return;
        }

        $this->userLat = $lat;
        $this->userLng = $lng;
        $this->location = '';

        $this->resetPage();
    }

    public function clearLocation(): void
    {
        $this->userLat = null;
        $this->userLng = null;
        $this->distance = 'any';

        if ($this->sortVal === 'nearest') {
            $this->sortVal = 'featured';
        }

        $this->resetPage();
    }

    /**
     * IDs of the businesses the current user has saved (empty for guests).
     *
     * @return array<int, int>
     */
    #[Computed]
    public function savedIds(): array
    {
        if (! Auth::check()) {
            return [];
        }

        /** @var User $user */
        $user = Auth::user();

        return $user->savedBusinesses()->pluck('businesses.id')->all();
    }

    public function toggleSaved(int $businessId, BusinessAnalytics $analytics): void
    {
        if (! Auth::check()) {
            $this->dispatch('open-auth-modal', tab: 'login');

            return;
        }

        /** @var User $user */
        $user = Auth::user();
        $business = Business::query()->publiclyVisible()->findOrFail($businessId);
        $changes = DB::transaction(function () use ($user, $business) {
            $changes = $user->savedBusinesses()->toggle($business->getKey());
            $user->activities()->create([
                'business_id' => $business->id,
                'action' => $changes['attached'] !== [] ? 'saved' : 'unsaved',
            ]);

            return $changes;
        });
        if ($changes['attached'] !== []) {
            $analytics->record($business, 'saves', request());
        }

        unset($this->savedIds, $this->businesses);
        $this->dispatch('favorites-updated');
    }

    #[On('toggle-saved-filter')]
    public function toggleSavedFilter(): void
    {
        $this->savedOnly = Auth::check() && ! $this->savedOnly;
        $this->resetPage();
    }

    public function showAllBusinesses(): void
    {
        $this->savedOnly = false;
        $this->resetPage();
        $this->dispatch('saved-filter-changed', active: false);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'location', 'category', 'sortVal', 'parking', 'insuranceType', 'distance', 'hasPerk', 'hasVideo'], true)) {
            $this->resetPage();
        }
    }

    public function selectCategory(string $category): void
    {
        abort_unless(in_array($category, ['All', ...Business::CATEGORIES], true), 422);

        if ($this->landingCity !== '') {
            $filters = array_filter([
                'search' => $this->search !== '' ? $this->search : null,
                'sortVal' => $this->sortVal !== 'featured' ? $this->sortVal : null,
                'miles' => $this->distance !== 'any' ? $this->distance : null,
                'saved' => $this->savedOnly ? 1 : null,
                'perk' => $this->hasPerk ? 1 : null,
                'video' => $this->hasVideo ? 1 : null,
                'view' => $this->displayMode !== 'list' ? $this->displayMode : null,
            ], fn (mixed $value): bool => $value !== null);

            if ($category !== 'All' && trim($this->location) === $this->landingCity) {
                $this->redirect(route('directory.landing', [
                    'category' => Str::slug($category),
                    'city' => Str::slug($this->landingCity),
                    ...$filters,
                ]), navigate: true);
            } else {
                $this->redirect(route('home', [
                    ...$filters,
                    ...($category !== 'All' ? ['category' => $category] : []),
                    ...(trim($this->location) !== '' ? ['location' => $this->location] : []),
                ]), navigate: true);
            }

            return;
        }

        $this->category = $category;
        $this->parking = 'any';
        $this->insuranceType = 'any';
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        if ($this->landingCity !== '') {
            $this->redirect(route('home'), navigate: true);

            return;
        }

        $this->reset(['search', 'location', 'category', 'sortVal', 'parking', 'insuranceType', 'distance', 'savedOnly', 'hasPerk', 'hasVideo']);
        $this->resetPage();
        $this->dispatch('saved-filter-changed', active: false);
    }

    #[On('business-updated')]
    public function refreshBusinesses(): void
    {
        unset($this->businesses);
    }

    public function editBusiness(int $id): void
    {
        $business = Business::query()->findOrFail($id);

        if (! Auth::check() || (! Auth::user()->is_admin && ! Auth::user()->is_super_admin && Auth::id() !== $business->user_id)) {
            abort(403, 'You are not authorized to edit this business.');
        }

        $this->dispatch('edit-business', businessId: $business->id);
    }

    public function deleteBusiness(int $id, BusinessDeletionService $businesses): void
    {
        $business = Business::query()->findOrFail($id);

        if (! Auth::check() || Auth::id() !== $business->user_id) {
            abort(403, 'You are not authorized to delete this business.');
        }

        $businesses->delete($business);

        $this->dispatch('business-updated');
    }
}; ?>

<div id="directory" x-data="nearMe({ autoPrompt: @js(auth()->guest()) })">
    {{-- Search Box --}}
    <div class="bg-white p-3 sm:p-4 rounded-2xl shadow-2xl max-w-4xl mx-auto grid grid-cols-1 md:grid-cols-12 gap-3 text-slate-800 -mt-10 relative z-10 mb-10">
        <div class="md:col-span-5 relative flex items-center">
            <i class="fa-solid fa-magnifying-glass text-slate-400 absolute left-4 text-sm"></i>
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="What are you looking for? (e.g. Coffee, Lawyer, Bakery)"
                class="w-full pl-11 pr-4 py-3 bg-slate-50 md:bg-transparent rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500/50">
        </div>
        <div class="md:col-span-4 relative flex items-center border-t md:border-t-0 md:border-l border-slate-200 pt-2 md:pt-0">
            <input type="text" wire:model.live.debounce.300ms="location" placeholder="City, State or Zip Code"
                class="w-full px-4 py-3 bg-slate-50 md:bg-transparent rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500/50">
        </div>
        <div class="md:col-span-3">
            <div class="w-full h-full min-h-12 bg-slate-900 text-white font-semibold rounded-xl text-sm flex items-center justify-center space-x-2">
                <i class="fa-solid fa-search"></i>
                <span>Search Directory</span>
            </div>
        </div>
    </div>

    {{-- Category Pills --}}
    <div class="flex flex-wrap items-center justify-center gap-1.5 mb-6 sm:mb-8 text-[11px] sm:text-xs">
        @foreach ($categories as $cat)
            <button
                wire:click="selectCategory('{{ $cat }}')"
                class="px-2.5 py-1 sm:px-3 sm:py-1.5 rounded-full font-medium whitespace-nowrap transition duration-200 border {{ $category === $cat ? 'bg-amber-500 text-slate-900 border-amber-500 font-bold shadow-sm' : 'bg-white text-slate-600 border-slate-200 hover:bg-amber-50 hover:text-slate-900 hover:border-amber-200' }}"
            >
                {{ $cat }}
            </button>
        @endforeach
    </div>

    {{-- Filter Header --}}
    <div class="mb-8 flex flex-col gap-3 border-b border-slate-200 pb-4">
        <div>
            <h2 class="text-xl font-bold text-slate-900">
                @if($category !== 'All') {{ $category }} Businesses @else All Local Businesses @endif
            </h2>
            <p class="text-xs text-slate-500 mt-1">@if ($this->businesses->total() >= 25) Showing {{ $this->businesses->count() }} of {{ $this->businesses->total() }} businesses @else Explore Verified Local Businesses @endif</p>
        </div>

        @if (trim($search) !== '' || trim($location) !== '' || $category !== 'All' || $hasPerk || $hasVideo || $savedOnly)
            <div class="flex flex-wrap gap-2" aria-label="Active directory filters">
                @if (trim($search) !== '')
                    <button type="button" wire:click="$set('search', '')" class="rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-[11px] font-semibold text-amber-800">Search: {{ $search }} <i class="fa-solid fa-xmark ml-1"></i></button>
                @endif
                @if (trim($location) !== '')
                    <button type="button" wire:click="$set('location', '')" class="rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-[11px] font-semibold text-amber-800">Location: {{ $location }} <i class="fa-solid fa-xmark ml-1"></i></button>
                @endif
                @if ($category !== 'All')
                    <button type="button" wire:click="selectCategory('All')" class="rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-[11px] font-semibold text-amber-800">{{ $category }} <i class="fa-solid fa-xmark ml-1"></i></button>
                @endif
                @if ($hasPerk)
                    <button type="button" wire:click="$set('hasPerk', false)" class="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-[11px] font-semibold text-emerald-800">Community perk <i class="fa-solid fa-xmark ml-1"></i></button>
                @endif
                @if ($hasVideo)
                    <button type="button" wire:click="$set('hasVideo', false)" class="rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-[11px] font-semibold text-amber-800">Video <i class="fa-solid fa-xmark ml-1"></i></button>
                @endif
                @if ($savedOnly)
                    <button type="button" wire:click="showAllBusinesses" class="rounded-full border border-red-200 bg-red-50 px-3 py-1 text-[11px] font-semibold text-red-700">Saved only <i class="fa-solid fa-xmark ml-1"></i></button>
                @endif
            </div>
        @endif

        <div class="flex min-w-0 flex-wrap items-center gap-2 lg:flex-nowrap" data-directory-filters>
            <label class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap text-[11px] font-semibold text-slate-600"><input type="checkbox" wire:model.live="hasPerk" class="rounded border-slate-300 text-amber-600"> Has Community Perk</label>
            <label class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap text-[11px] font-semibold text-slate-600"><input type="checkbox" wire:model.live="hasVideo" class="rounded border-slate-300 text-amber-600"> Has Video</label>
            @if ($category === 'Dining & Food')
                <label for="parking-select" class="shrink-0 whitespace-nowrap text-xs font-semibold text-slate-500"><i class="fa-solid fa-square-parking mr-1 text-amber-600"></i>Parking:</label>
                <select id="parking-select" wire:model.live="parking" class="w-24 min-w-0 rounded-lg border border-slate-200 bg-white px-1.5 py-1.5 text-[11px]! text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500">
                    <option value="any">Any</option>
                    <option value="yes">Free parking</option>
                    <option value="no">No free parking</option>
                </select>
            @endif
            @if ($category === 'Insurance')
                <label for="insurance-type-select" class="shrink-0 whitespace-nowrap text-xs font-semibold text-slate-500"><i class="fa-solid fa-shield-halved mr-1 text-amber-600"></i>Type:</label>
                <select id="insurance-type-select" wire:model.live="insuranceType" class="w-24 min-w-0 rounded-lg border border-slate-200 bg-white px-1.5 py-1.5 text-[11px]! text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500">
                    <option value="any">All types</option>
                    @foreach (Business::INSURANCE_TYPES as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            @endif
            @if ($category !== 'All' || trim($search) !== '' || trim($location) !== '' || $hasPerk || $hasVideo)
                <button type="button" wire:click="resetFilters"
                        class="shrink-0 whitespace-nowrap rounded-lg border border-slate-200 px-2 py-1.5 text-[11px]! font-semibold text-slate-600 transition hover:bg-amber-50 hover:text-slate-900">
                    <i class="fa-solid fa-xmark mr-1"></i> Clear Filters
                </button>
            @endif
            <div class="flex flex-nowrap items-center gap-1.5 whitespace-nowrap" data-near-me>
                <label for="distance-select" class="shrink-0 text-[11px] font-semibold text-slate-500"><i class="fa-solid fa-location-crosshairs mr-1 text-amber-600"></i>Distance:</label>
                <select id="distance-select" wire:model.live="distance" @change="if ($event.target.value !== 'any' && $wire.userLat === null && ! /^\d{5}$/.test($wire.location.trim())) locate()"
                        class="w-28 min-w-0 rounded-lg border border-slate-200 bg-white px-1.5 py-1.5 text-[11px]! text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500">
                    <option value="any">Any distance</option>
                    @foreach ($this::DISTANCES as $miles)
                        <option value="{{ $miles }}">Within {{ $miles }} miles</option>
                    @endforeach
                </select>
                @if ($this->hasLocation())
                    <button type="button" wire:click="clearLocation" class="shrink-0 text-xs font-semibold text-slate-500 hover:text-slate-800" title="Stop using my location" data-clear-location>
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                @else
                    <button type="button" @click="locate()" class="shrink-0 rounded-lg border border-slate-200 px-2 py-1.5 text-[11px]! font-semibold text-slate-700 transition hover:bg-amber-50" aria-label="Use my current location" title="Use my current location" data-use-location>
                        <i class="fa-solid fa-location-dot text-amber-600" :class="{ 'animate-pulse': busy }" aria-hidden="true"></i>
                    </button>
                @endif
            </div>
            <div class="flex min-w-0 flex-nowrap items-center gap-1.5 whitespace-nowrap">
                <label for="sort-select" class="shrink-0 text-[11px] font-semibold text-slate-500">Sort By:</label>
                <select id="sort-select" wire:model.live="sortVal" class="w-48 min-w-0 rounded-lg border border-slate-200 bg-white px-1.5 py-1.5 text-[11px]! text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500">
                    <option value="featured">Featured First</option>
                    @if ($this->hasLocation())
                        <option value="nearest">Nearest (Featured First)</option>
                    @endif
                    <option value="rating">Highest Rated (Featured First)</option>
                    <option value="name">Name A-Z (Featured First)</option>
                </select>
            </div>
        </div>
        <p x-show="error" x-text="error" x-cloak role="status" class="text-[11px] text-red-600"></p>
    </div>

    {{-- Saved filter, nothing saved yet --}}
    @if ($savedOnly && $this->businesses->count() === 0)
        <div data-saved-empty class="text-center py-16 bg-white rounded-3xl border border-dashed border-slate-300">
            <div class="w-16 h-16 bg-amber-50 text-amber-600 rounded-full flex items-center justify-center mx-auto mb-4 text-2xl">
                <i class="fa-solid fa-heart"></i>
            </div>
            <h3 class="text-lg font-bold text-slate-800">No saved businesses yet</h3>
            <p class="text-sm text-slate-500 max-w-sm mx-auto mt-1 mb-6">Tap the heart icon on any listing to save it here for later.</p>
            <button type="button" wire:click="showAllBusinesses" class="px-4 py-2 bg-slate-900 text-white rounded-xl text-xs font-medium hover:bg-slate-800">Browse All Businesses</button>
        </div>
    @endif

    @if ($this->businesses->count() > 0 || $displayMode === 'map')
        <div class="mb-4 flex justify-end" role="group" aria-label="Directory view">
            <button
                type="button"
                wire:click="showList"
                aria-pressed="{{ $displayMode === 'list' ? 'true' : 'false' }}"
                class="inline-flex items-center gap-2 rounded-l-xl border border-slate-200 px-3 py-2 text-xs font-semibold transition {{ $displayMode === 'list' ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 hover:bg-amber-50' }}"
                data-directory-view="list"
            >
                <i class="fa-solid fa-list" aria-hidden="true"></i>
                List
            </button>
            <button
                type="button"
                wire:click="showMap"
                aria-pressed="{{ $displayMode === 'map' ? 'true' : 'false' }}"
                class="inline-flex items-center gap-2 rounded-r-xl border-y border-r border-slate-200 px-3 py-2 text-xs font-semibold transition {{ $displayMode === 'map' ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 hover:bg-amber-50' }}"
                data-directory-view="map"
            >
                <i class="fa-solid fa-map-location-dot" aria-hidden="true"></i>
                Map
            </button>
        </div>
    @endif

    {{-- Directory Grid --}}
    @if ($this->businesses->count() > 0 || $displayMode === 'map')
        <div class="{{ $displayMode === 'map' ? 'grid items-start gap-6 lg:grid-cols-2' : '' }}">
        @if ($displayMode === 'map')
                <template x-if="$store.cookieConsent.media">
                    <section
                        x-data="directoryMap"
                        data-directory-map
                        data-map-marker-count="{{ min(count($this->mapMarkers), 250) }}"
                        data-map-markers="{{ json_encode(array_slice($this->mapMarkers, 0, 250), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) }}"
                        aria-label="Map of matching businesses"
                        class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
                    >
                        <div
                            x-ref="map"
                            wire:ignore
                            class="h-[55vh] min-h-80 w-full sm:h-[32rem]"
                            role="region"
                            aria-label="Interactive business map"
                        ></div>
                        <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500">
                            Move the map to search this area. Showing up to 250 matching businesses with saved locations.
                            @if (count($this->mapMarkers) > 250) Zoom in to see more results. @endif
                            Map tiles © OpenStreetMap contributors.
                        </p>
                    </section>
                </template>
                <x-external-media-consent />
        @endif
        <div>
            @if ($displayMode === 'map')
                <p class="mb-3 text-xs text-slate-500">The list shows results in the visible map area.</p>
            @endif
            @if ($this->businesses->isEmpty())
                <p class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">No matching businesses in this area. Move the map or adjust your filters.</p>
            @endif
            <div class="grid grid-cols-1 gap-4 {{ $displayMode === 'map' ? '' : 'md:grid-cols-2 lg:grid-cols-3' }}" wire:loading.class="opacity-50">
                @foreach ($this->businesses as $business)
                <div
                    wire:key="business-{{ $business->id }}"
                    data-business-analytics="{{ route('businesses.engagement', $business) }}"
                    data-business-website="{{ $business->websiteLink() === $business->website ? $business->website : '' }}"
                    @php
                        $foodPhotos = $business->availableFoodPhotos();
                        $foodPhotoUrls = array_map(fn (string $photo): string => asset('storage/'.$photo), $foodPhotos);
                    @endphp
                    x-data="{ lightboxOpen: false, currentPhoto: 0, photos: @js($foodPhotoUrls) }"
                    @keydown.escape.window="lightboxOpen = false"
                    @keydown.left.window="if (lightboxOpen) currentPhoto = (currentPhoto - 1 + photos.length) % photos.length"
                    @keydown.right.window="if (lightboxOpen) currentPhoto = (currentPhoto + 1) % photos.length"
                    @click="if (! $event.target.closest('a, button')) $dispatch('open-business-details', { businessId: {{ $business->id }} })"
                    class="cursor-pointer bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-sm hover:shadow-xl transition-all duration-300 flex flex-col group"
                >
                    <div class="relative h-40 overflow-hidden bg-slate-100">
                        <img src="{{ $business->canAccessLogo() ? ($business->availableImageUrl() ?? asset(\App\Models\Business::DEFAULT_IMAGE_PATH)) : asset(\App\Models\Business::DEFAULT_IMAGE_PATH) }}"
                            data-fallback="{{ asset(\App\Models\Business::DEFAULT_IMAGE_PATH) }}"
                            onerror="if (this.src !== this.dataset.fallback) this.src = this.dataset.fallback"
                            alt="{{ $business->name }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                        <div class="absolute inset-0 bg-linear-to-t from-slate-900/60 via-transparent to-transparent"></div>
                        @if ($foodPhotos)
                            <button
                                type="button"
                                @click.stop="lightboxOpen = true; currentPhoto = 0"
                                class="absolute bottom-3 right-3 rounded-lg bg-slate-950/75 px-2.5 py-1.5 text-[11px] font-bold text-white backdrop-blur-sm transition hover:bg-amber-500 hover:text-slate-950"
                                data-food-photo-lightbox-trigger
                            >
                                <i class="fa-regular fa-images mr-1"></i>View {{ count($foodPhotos) }} food {{ Str::plural('photo', count($foodPhotos)) }}
                            </button>
                        @endif

                        <div class="absolute top-3 left-3 flex flex-col items-start gap-1.5 {{ auth()->check() && auth()->id() === $business->user_id ? 'max-w-[calc(100%-9.5rem)]' : 'max-w-[calc(100%-4.5rem)]' }}">
                            <span class="max-w-full truncate bg-slate-900/80 backdrop-blur-md text-amber-400 text-[11px] font-semibold px-2.5 py-1 rounded-lg" title="{{ $business->category }}">{{ $business->category }}</span>
                            @if ($business->isFeatured())
                                <span class="bg-amber-400 text-slate-950 text-[11px] font-bold px-2 py-1 rounded-lg flex items-center gap-1" data-featured-tag>
                                    <i class="fa-solid fa-star text-[9px]"></i> Featured
                                </span>
                            @elseif (\App\Services\SubscriptionGating::getEffectiveTier($business) === 'standard')
                                <span class="bg-slate-700 text-white text-[11px] font-semibold px-2 py-1 rounded-lg flex items-center gap-1">
                                    <i class="fa-solid fa-check text-[9px]"></i> Standard
                                </span>
                            @endif
                        </div>

                        <button
                            @click.stop="$wire.toggleSaved({{ $business->id }})"
                            class="absolute top-3 right-3 w-9 h-9 rounded-full bg-white/80 hover:bg-white backdrop-blur-md flex items-center justify-center text-slate-700 hover:text-red-500 transition shadow-md"
                            title="{{ auth()->check() ? 'Save business' : 'Log in to save businesses' }}"
                        >
                            @if (in_array($business->id, $this->savedIds, true))
                                <i class="fa-solid fa-heart text-sm text-red-500"></i>
                            @else
                                <i class="fa-regular fa-heart text-sm"></i>
                            @endif
                        </button>

                        @auth
                            @if (auth()->user()->is_admin || auth()->user()->is_super_admin || auth()->id() === $business->user_id)
                                <button
                                    wire:click="editBusiness({{ $business->id }})"
                                    class="absolute top-3 right-12 w-9 h-9 rounded-full bg-white/80 hover:bg-amber-500 hover:text-slate-950 backdrop-blur-md flex items-center justify-center text-slate-700 transition shadow-md"
                                    title="Edit listing"
                                >
                                    <i class="fa-solid fa-pen text-sm"></i>
                                </button>
                                <button
                                    wire:click="deleteBusiness({{ $business->id }})"
                                    data-toastr-confirm="Remove {{ $business->name }} from the directory? This cannot be undone."
                                    data-toastr-type="danger"
                                    data-toastr-confirm-label="Remove listing"
                                    class="absolute top-3 right-21 w-9 h-9 rounded-full bg-white/80 hover:bg-red-500 hover:text-white backdrop-blur-md flex items-center justify-center text-slate-700 transition shadow-md"
                                    title="Delete listing"
                                >
                                    <i class="fa-solid fa-trash text-sm"></i>
                                </button>
                                @if ($business->is_verified && ! auth()->user()->is_admin && ! auth()->user()->is_super_admin)
                                    <button
                                        @click="$dispatch('open-subscription-modal', { businessId: {{ $business->id }} })"
                                        class="absolute top-3 right-30 w-9 h-9 rounded-full bg-amber-500 hover:bg-amber-400 text-slate-950 backdrop-blur-md flex items-center justify-center font-bold transition shadow-md"
                                        title="Upgrade subscription"
                                    >
                                        <i class="fa-solid fa-bolt text-sm"></i>
                                    </button>
                                @endif
                            @endif
                        @endauth

                        <div class="absolute inset-x-3 bottom-3 flex items-center justify-between gap-3">
                            <div class="flex min-w-0 items-center space-x-2 text-xs font-medium text-white ml-1">
                                <i class="fa-solid fa-location-dot shrink-0 text-amber-400"></i>
                                <span class="truncate">{{ $business->location }}</span>
                            </div>
                            @if ($business->is_claimed && ! $business->is_verified)
                                <span class="shrink-0 rounded-full bg-amber-500 px-2.5 py-1 text-xs font-semibold text-slate-950 shadow-md">Pending verification</span>
                            @endif
                        </div>
                    </div>

                    <template x-teleport="body">
                        <div
                            x-show="lightboxOpen"
                            x-cloak
                            x-transition.opacity
                            role="dialog"
                            aria-modal="true"
                            aria-label="{{ $business->name }} food photos"
                            class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/95 p-4 sm:p-8"
                            data-food-photo-lightbox
                            @click.self="lightboxOpen = false"
                        >
                            <button type="button" @click="lightboxOpen = false" class="absolute right-4 top-4 flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" aria-label="Close food photo gallery">
                                <i class="fa-solid fa-xmark text-xl"></i>
                            </button>

                            <button type="button" x-show="photos.length > 1" @click="currentPhoto = (currentPhoto - 1 + photos.length) % photos.length" class="absolute left-3 flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20 sm:left-8" aria-label="Previous food photo">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>

                            <figure class="flex max-h-[90vh] max-w-5xl flex-col items-center">
                                <img :src="photos[currentPhoto]" alt="{{ $business->name }} food photo" class="max-h-[78vh] max-w-full rounded-2xl object-contain shadow-2xl">
                                <figcaption class="mt-4 rounded-full bg-white/10 px-4 py-2 text-sm font-semibold text-white" x-text="`${currentPhoto + 1} / ${photos.length}`"></figcaption>
                            </figure>

                            <button type="button" x-show="photos.length > 1" @click="currentPhoto = (currentPhoto + 1) % photos.length" class="absolute right-3 flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20 sm:right-8" aria-label="Next food photo">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        </div>
                    </template>

                    <div class="p-4 grow flex flex-col justify-between">
                        <div>
                            <div class="flex justify-between items-start mb-2">
                                <h3 class="font-bold text-slate-900 text-base group-hover:text-amber-600 transition-colors line-clamp-1">
                                    @if ($business->isPubliclyVisible())
                                        <a wire:navigate href="{{ route('businesses.show', $business) }}" @click.stop>{{ $business->name }}</a>
                                    @else
                                        {{ $business->name }}
                                    @endif
                                </h3>
                                <div class="flex items-center space-x-1 bg-amber-50 text-amber-800 px-2 py-0.5 rounded-md text-xs font-bold shrink-0">
                                    <x-review-stars :rating="$business->reviews_avg_rating" :count="$business->reviews_count" />
                                    @if ($business->reviews_count > 0)
                                        <span>{{ number_format($business->reviews_avg_rating, 1) }} ({{ $business->reviews_count }})</span>
                                    @else
                                        <span class="sr-only">No reviews</span>
                                    @endif
                                </div>
                            </div>
                            @if ($business->reviews_count > 0)
                                <p class="mb-2 text-[10px] text-slate-500">May include receipt-checked reviews</p>
                            @endif

                            @if ($business->distance_miles !== null)
                                <span class="inline-flex items-center gap-1.5 mb-3 mr-1 text-[11px] font-semibold rounded-md px-2 py-0.5 bg-amber-50 text-amber-700" data-distance-badge>
                                    <i class="fa-solid fa-location-dot"></i>
                                    {{ $business->distance_miles < 0.1 ? 'Less than 0.1' : number_format($business->distance_miles, 1) }} mi away
                                </span>
                            @endif
                            @if ($business->hasAvailablePerk())
                                <span class="inline-flex rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">Member Perk</span>
                            @endif
                            @if (app(\App\Services\YouTubeVideo::class)->embedUrls($business->youtube_videos))
                                <span class="inline-flex rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700">Video Spotlight</span>
                            @endif

                            @if ($business->free_parking !== null && $business->category === 'Dining & Food')
                                <span class="inline-flex items-center gap-1.5 mb-3 text-[11px] font-semibold rounded-md px-2 py-0.5 {{ $business->free_parking ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}" data-parking-badge>
                                    <i class="fa-solid fa-square-parking"></i>
                                    {{ $business->free_parking ? 'Free parking' : 'No free parking' }}
                                </span>
                            @endif

                            @if ($business->description)
                                <p class="text-xs text-slate-500 line-clamp-2 mb-4 leading-relaxed">{{ app(\App\Services\BusinessDescription::class)->plainText($business) }}</p>
                            @endif

                            @if ($business->websiteLink())
                                <a
                                    href="{{ $business->websiteLink() }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 text-xs text-amber-600 font-semibold hover:underline mb-3"
                                >
                                    <i class="fa-solid fa-globe"></i>
                                    <span>Visit Website</span>
                                </a>
                            @endif

                            @if ($socialLinks = $business->availableSocialLinks())
                                <div class="mb-4 flex flex-wrap gap-2" data-listing-social-links>
                                    @foreach ($socialLinks as $label => $link)
                                        <a
                                            href="{{ $link['url'] }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            @click.stop
                                            aria-label="{{ $business->name }} on {{ $label }}"
                                            title="{{ $label }}"
                                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 text-xs font-semibold text-slate-600 transition hover:border-amber-300 hover:bg-amber-50 hover:text-amber-700"
                                        >
                                            <i class="{{ $link['icon'] }}"></i>
                                            <span>{{ $label }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            @endif

                            @if ($business->address)
                                <a
                                    href="https://www.google.com/maps/search/?api=1&query={{ urlencode(trim($business->streetAddress() . ', ' . $business->location . ' ' . $business->zip)) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    @click.stop
                                    class="flex items-start gap-1.5 text-xs text-slate-500 hover:text-amber-600 mb-4 transition-colors"
                                    title="Open in Google Maps"
                                >
                                    <i class="fa-solid fa-location-dot text-amber-600 mt-0.5"></i>
                                    <span class="underline decoration-dotted underline-offset-2">{{ $business->streetAddress() }}</span>
                                </a>
                            @endif

                            @if (! empty($business->tags))
                                <div class="flex flex-wrap gap-1 mb-4">
                                    @foreach ($business->tags as $tag)
                                        <span class="bg-slate-100 text-slate-600 text-[10px] px-2 py-0.5 rounded-md font-medium">#{{ $tag }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div
                            @if ($business->isPubliclyVisible())
                                x-data="businessShare"
                                data-business-share
                                data-share-url="{{ route('businesses.show', $business) }}"
                                data-share-title="{{ $business->name }}"
                                @click.stop
                                @click.outside="open = false"
                                @keydown.escape.stop="open = false; $refs.shareButton.focus()"
                            @endif
                            class="border-t border-slate-100 pt-3"
                        >
                            <div class="flex items-center justify-between gap-2">
                                @if ($business->is_claimed && $business->verificationExpired())
                                    <span class="text-xs text-amber-700">Re-verification due</span>
                                @elseif ($business->is_claimed && $business->is_verified)
                                    <span class="text-xs text-slate-400">Verified Black-Owned</span>
                                @else
                                    <span></span>
                                @endif
                                <div class="flex items-center gap-3">
                                    @if ($business->isPubliclyVisible())
                                        <button type="button" x-ref="shareButton" @click="open = !open" :aria-expanded="open" aria-label="Share {{ $business->name }}" class="inline-flex items-center gap-1 text-xs font-bold text-slate-600 hover:text-amber-700">
                                            <i class="fa-solid fa-share-nodes" aria-hidden="true"></i> Share
                                        </button>
                                    @endif
                                    @if ($business->phone)
                                        <a href="tel:{{ $business->phone }}" class="text-xs font-bold text-amber-600 hover:text-amber-700 flex items-center space-x-1">
                                            <span>Call</span>
                                            <i class="fa-solid fa-phone text-[10px]"></i>
                                        </a>
                                    @endif
                                </div>
                            </div>
                            @if ($business->isPubliclyVisible())
                                <div x-show="open" x-cloak class="mt-3 space-y-3 rounded-xl bg-slate-50 p-3" aria-label="Sharing options for {{ $business->name }}">
                                    <div class="flex flex-wrap gap-2">
                                        <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode(route('businesses.show', $business)) }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:border-amber-400">
                                            <i class="fa-brands fa-facebook" aria-hidden="true"></i> Facebook
                                        </a>
                                        <button type="button" x-show="canShare" @click="share()" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:border-amber-400">Share to apps</button>
                                        <button type="button" @click="copy()" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:border-amber-400">Copy link</button>
                                    </div>
                                    <p class="text-xs text-slate-500">Instagram and TikTok may appear in your device's share sheet; availability varies.</p>
                                    <label class="block text-xs font-semibold text-slate-600">
                                        Listing link
                                        <input type="text" readonly value="{{ route('businesses.show', $business) }}" @click="$el.select()" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs text-slate-600">
                                    </label>
                                    <p x-show="copied" x-cloak role="status" class="text-xs text-emerald-700">Link copied.</p>
                                    <p x-show="error" x-cloak x-text="error" role="alert" class="text-xs text-red-700"></p>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        @if ($this->businesses->hasPages())
            <nav class="mt-6 flex justify-center" aria-label="Business directory pagination">
                <div class="inline-flex items-center gap-3">
                    <button
                        type="button"
                        wire:click="previousPage"
                        @disabled($this->businesses->onFirstPage())
                        class="inline-flex h-9 items-center rounded-lg border border-slate-200 px-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        aria-label="Previous page"
                    >
                        <i class="fa-solid fa-chevron-left mr-2 text-xs" aria-hidden="true"></i>
                        Previous
                    </button>

                    <span class="text-sm text-slate-600">
                        Page <span class="font-semibold text-slate-900">{{ $this->businesses->currentPage() }}</span>
                        of <span class="font-semibold text-slate-900">{{ $this->businesses->lastPage() }}</span>
                    </span>

                    <button
                        type="button"
                        wire:click="nextPage"
                        @disabled($this->businesses->currentPage() >= $this->businesses->lastPage())
                        class="inline-flex h-9 items-center rounded-lg border border-slate-200 px-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        aria-label="Next page"
                    >
                        Next
                        <i class="fa-solid fa-chevron-right ml-2 text-xs" aria-hidden="true"></i>
                    </button>
                </div>
            </nav>
        @endif
        </div>
        </div>
    @else
        <div class="text-center py-16 bg-white rounded-3xl border border-dashed border-slate-300">
            <div class="w-16 h-16 bg-amber-50 text-amber-600 rounded-full flex items-center justify-center mx-auto mb-4 text-2xl">
                <i class="fa-solid fa-store"></i>
            </div>
            <h3 class="text-lg font-bold text-slate-800">No businesses found</h3>
            <p class="text-sm text-slate-500 max-w-sm mx-auto mt-1 mb-6">We couldn't find any listings matching your search criteria. Try adjusting your filters or location.</p>
            <button wire:click="resetFilters" class="px-4 py-2 bg-slate-900 text-white rounded-xl text-xs font-medium hover:bg-slate-800">Clear All Filters</button>
        </div>
    @endif
</div>
