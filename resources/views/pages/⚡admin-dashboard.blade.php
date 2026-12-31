<?php

use App\Models\User;
use App\Models\Business;
use App\Services\AccountDeletionService;
use App\Services\AdminUserPlanService;
use App\Services\SubscriptionGating;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('layouts.app')]
#[Title('Admin Dashboard | Noir Directory')]
class extends Component
{
    use WithPagination;

    #[Url]
    public string $section = 'analytics';
    public string $timeFilter = 'day';
    public string $businessStatus = 'pending';
    public string $businessSearch = '';
    public ?int $editingUserId = null;
    public string $editingUserName = '';
    public string $editingUserEmail = '';
    public string $editingUserPassword = '';
    public string $editingUserPasswordConfirm = '';
    public bool $editingUserIsAdmin = false;
    public bool $showAddUserModal = false;
    public string $newUserName = '';
    public string $newUserEmail = '';
    public string $newUserPassword = '';
    public string $newUserPasswordConfirm = '';
    public bool $newUserIsAdmin = false;

    public function boot(): void
    {
        abort_unless(Auth::user()?->is_admin, 403);
    }

    public function mount(): void
    {
        abort_unless(Auth::check() && Auth::user()->is_admin, 403);
    }

    public function setSection(string $section): void
    {
        $this->section = $section;
        $this->resetPage();
    }

    public function setTimeFilter(string $filter): void
    {
        $this->timeFilter = $filter;
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['businessStatus', 'businessSearch'])) {
            $this->resetPage();
        }
    }

    public function getTotalUsers(): int
    {
        return User::where('is_admin', false)->count();
    }

    public function getActiveUsersCount(): ?int
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        $now = now();
        $minutes = min(5, (int) config('session.lifetime'));

        return DB::connection(config('session.connection'))
            ->table(config('session.table'))
            ->whereNotNull('user_id')
            ->whereBetween('last_activity', [$now->copy()->subMinutes($minutes)->timestamp, $now->timestamp])
            ->whereIn('user_id', User::query()->where('is_active', true)->select('id'))
            ->distinct()
            ->count('user_id');
    }

    /** @return array{total: int, unclaimed: int, claimed: int, pending: int, verified: int} */
    public function getListingFunnel(): array
    {
        $counts = Business::query()->selectRaw(
            'COUNT(*) as total,
            COUNT(CASE WHEN is_claimed = ? THEN 1 END) as unclaimed,
            COUNT(CASE WHEN is_claimed = ? THEN 1 END) as claimed,
            COUNT(CASE WHEN is_claimed = ? AND is_verified = ? THEN 1 END) as pending,
            COUNT(CASE WHEN is_claimed = ? AND is_verified = ? THEN 1 END) as verified',
            [false, true, true, false, true, true],
        )->firstOrFail();

        return [
            'total' => (int) $counts->total,
            'unclaimed' => (int) $counts->unclaimed,
            'claimed' => (int) $counts->claimed,
            'pending' => (int) $counts->pending,
            'verified' => (int) $counts->verified,
        ];
    }

    public function getUsersByPlan(): array
    {
        return User::query()
            ->where('is_admin', false)
            ->get()
            ->groupBy(fn (User $user): string => SubscriptionGating::getOwnerTier($user))
            ->map->count()
            ->only([SubscriptionGating::TIER_FREE, SubscriptionGating::TIER_STANDARD, SubscriptionGating::TIER_PRO])
            ->union([
                SubscriptionGating::TIER_FREE => 0,
                SubscriptionGating::TIER_STANDARD => 0,
                SubscriptionGating::TIER_PRO => 0,
            ])
            ->all();
    }

    public function getNewUsersTrend(): array
    {
        $query = User::query();
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            // SQLite
            $results = match ($this->timeFilter) {
                'day' => $query->where('created_at', '>=', now()->startOfDay())
                    ->selectRaw('strftime("%H:00", created_at) as period, COUNT(*) as count')
                    ->groupBy(DB::raw('strftime("%H:00", created_at)'))
                    ->orderBy('period')
                    ->get(),
                'week' => $query->where('created_at', '>=', now()->startOfWeek())
                    ->selectRaw('strftime("%w", created_at) as period, COUNT(*) as count')
                    ->groupBy(DB::raw('strftime("%w", created_at)'))
                    ->orderBy(DB::raw('CASE strftime("%w", created_at) WHEN "0" THEN 1 WHEN "1" THEN 2 WHEN "2" THEN 3 WHEN "3" THEN 4 WHEN "4" THEN 5 WHEN "5" THEN 6 ELSE 7 END'))
                    ->get(),
                'year' => $query->where('created_at', '>=', now()->startOfYear())
                    ->selectRaw('strftime("%m", created_at) as period, COUNT(*) as count')
                    ->groupBy(DB::raw('strftime("%m", created_at)'))
                    ->orderBy('period')
                    ->get(),
                default => $query->where('created_at', '>=', now()->startOfMonth())
                    ->selectRaw('strftime("%d", created_at) as period, COUNT(*) as count')
                    ->groupBy(DB::raw('strftime("%d", created_at)'))
                    ->orderBy('period')
                    ->get(),
            };
        } else {
            // MySQL: include sort expression in GROUP BY for strict mode compliance
            $results = match ($this->timeFilter) {
                'day' => $query->where('created_at', '>=', now()->startOfDay())
                    ->selectRaw('DATE_FORMAT(created_at, "%H:00") as period, COUNT(*) as count')
                    ->groupBy(DB::raw('DATE_FORMAT(created_at, "%H:00")'))
                    ->orderBy('period')
                    ->get(),
                'week' => $query->where('created_at', '>=', now()->startOfWeek())
                    ->selectRaw('DAYNAME(created_at) as period, COUNT(*) as count')
                    ->groupBy(DB::raw('DAYNAME(created_at)'), DB::raw('DAYOFWEEK(created_at)'))
                    ->orderBy(DB::raw('DAYOFWEEK(created_at)'))
                    ->get(),
                'year' => $query->where('created_at', '>=', now()->startOfYear())
                    ->selectRaw('MONTHNAME(created_at) as period, COUNT(*) as count')
                    ->groupBy(DB::raw('MONTHNAME(created_at)'), DB::raw('MONTH(created_at)'))
                    ->orderBy(DB::raw('MONTH(created_at)'))
                    ->get(),
                default => $query->where('created_at', '>=', now()->startOfMonth())
                    ->selectRaw('DATE_FORMAT(created_at, "%d") as period, COUNT(*) as count')
                    ->groupBy(DB::raw('DATE_FORMAT(created_at, "%d")'))
                    ->orderBy('period')
                    ->get(),
            };
        }

        // Convert to array with period => count mapping
        $data = [];
        foreach ($results as $row) {
            $period = $driver === 'sqlite'
                ? match ($this->timeFilter) {
                    'week' => CarbonImmutable::create(2026, 1, 4)->addDays((int) $row->period)->format('l'),
                    'year' => CarbonImmutable::create(2026, (int) $row->period, 1)->format('F'),
                    default => $row->period,
                }
                : $row->period;
            $data[$period] = $row->count;
        }

        return $data;
    }

    #[Computed]
    public function businesses()
    {
        $query = Business::query()->with('user');

        if ($this->businessStatus !== 'all') {
            $query->where('is_verified', $this->businessStatus === 'verified');
        }

        if ($this->businessSearch) {
            $query->where(function ($q) {
                $q->where('name', 'like', "%{$this->businessSearch}%")
                    ->orWhere('location', 'like', "%{$this->businessSearch}%")
                    ->orWhereHas('user', function ($uq) {
                        $uq->where('email', 'like', "%{$this->businessSearch}%")
                            ->orWhere('name', 'like', "%{$this->businessSearch}%");
                    });
            });
        }

        return $query->latest()->paginate(10);
    }

    #[Computed]
    public function users()
    {
        return User::with('businesses')->where('is_admin', false)->latest()->paginate(10);
    }

    public function filterBusinesses(): void
    {
        // This method is called by wire:submit on the form
        // Livewire will automatically re-compute businesses() after property updates
    }

    public function openAddUserModal(): void
    {
        $this->showAddUserModal = true;
    }

    public function closeAddUserModal(): void
    {
        $this->showAddUserModal = false;
        $this->newUserName = '';
        $this->newUserEmail = '';
        $this->newUserPassword = '';
        $this->newUserPasswordConfirm = '';
        $this->newUserIsAdmin = false;
    }

    public function saveAddUser(): void
    {
        abort_unless(! $this->newUserIsAdmin || Auth::user()?->is_super_admin, 403);

        $this->validate([
            'newUserName' => 'required|string|max:255',
            'newUserEmail' => 'required|email|max:255|unique:users,email',
            'newUserPassword' => 'required|string|min:8',
            'newUserPasswordConfirm' => 'required|same:newUserPassword',
        ]);

        User::create([
            'name' => $this->newUserName,
            'email' => $this->newUserEmail,
            'password' => Hash::make($this->newUserPassword),
            'is_admin' => $this->newUserIsAdmin,
            'is_active' => true,
        ]);

        session()->flash('status', 'User created successfully.');
        $this->closeAddUserModal();
    }

    public function openEditUserModal(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->assertCanManageUser($user, allowSelf: false);
        $this->editingUserId = $userId;
        $this->editingUserName = $user->name;
        $this->editingUserEmail = $user->email;
        $this->editingUserIsAdmin = $user->is_admin;
    }

    public function saveEditUser(): void
    {
        if (!$this->editingUserId) {
            return;
        }

        $rules = [];

        if (filled($this->editingUserPassword)) {
            $rules['editingUserPassword'] = 'required|string|min:8';
            $rules['editingUserPasswordConfirm'] = 'required|same:editingUserPassword';
        }

        if (!empty($rules)) {
            $this->validate($rules);
        }

        $user = User::findOrFail($this->editingUserId);
        $this->assertCanManageUser($user, allowSelf: false);

        $roleChanged = $user->is_admin !== $this->editingUserIsAdmin;
        abort_unless(! $roleChanged || Auth::user()?->is_super_admin, 403);
        abort_if($user->is_super_admin && ! $this->editingUserIsAdmin, 403);

        $updateData = [];

        if (filled($this->editingUserPassword)) {
            $updateData['password'] = Hash::make($this->editingUserPassword);
        }

        $updateData['is_admin'] = $this->editingUserIsAdmin;

        if (filled($this->editingUserPassword) || $roleChanged) {
            $updateData['auth_session_version'] = $user->auth_session_version + 1;
            $updateData['remember_token'] = Str::random(60);
        }

        $user->forceFill($updateData)->save();

        $this->editingUserId = null;
        $this->editingUserPassword = '';
        $this->editingUserPasswordConfirm = '';
        $this->editingUserIsAdmin = false;
        session()->flash('status', "{$user->name} has been updated successfully.");
    }

    public function cancelEditUser(): void
    {
        $this->editingUserId = null;
        $this->editingUserName = '';
        $this->editingUserEmail = '';
        $this->editingUserPassword = '';
        $this->editingUserPasswordConfirm = '';
        $this->editingUserIsAdmin = false;
    }

    public function makeAdmin(int $userId): void
    {
        abort_unless(Auth::user()?->is_super_admin, 403);
        $user = User::findOrFail($userId);
        $this->assertCanManageUser($user);
        $user->forceFill([
            'is_admin' => true,
            'auth_session_version' => $user->auth_session_version + 1,
            'remember_token' => Str::random(60),
        ])->save();
        session()->flash('status', "{$user->name} is now an admin.");
    }

    public function toggleUserStatus(int $userId): void
    {
        $user = DB::transaction(function () use ($userId): User {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $this->assertCanManageUser($user, allowSelf: false);

            if ($user->is_active && $user->is_super_admin) {
                $this->assertNotLastSuperAdmin($user, activeOnly: true);
            }

            $user->is_active = ! $user->is_active;

            if (! $user->is_active) {
                $user->auth_session_version++;
                $user->setRememberToken(Str::random(60));
            }

            $user->save();

            return $user;
        });
        $status = $user->is_active ? 'activated' : 'deactivated';
        session()->flash('status', "{$user->name} has been {$status}.");
    }

    public function deleteUser(int $userId, AccountDeletionService $accounts): void
    {
        $user = User::findOrFail($userId);
        $this->assertCanManageUser($user, allowSelf: false);
        $this->assertNotLastSuperAdmin($user);
        $accounts->delete($user);
        session()->flash('status', 'User deleted successfully.');
    }

    public function upgradeUserTier(int $userId, string $tier, AdminUserPlanService $plans): void
    {
        abort_unless(Auth::user()->is_super_admin, 403);

        $plans->upgrade(User::findOrFail($userId), $tier);
        session()->flash('status', 'Complimentary plan access granted successfully.');
    }

    public function removeUserTier(int $userId, AdminUserPlanService $plans): void
    {
        abort_unless(Auth::user()->is_super_admin, 403);

        $plans->remove(User::findOrFail($userId));
        session()->flash('status', 'Complimentary plan access removed. Paid subscriptions have not been changed.');
    }

    public function makeSuperAdmin(int $userId): void
    {
        abort_unless(Auth::user()->is_super_admin, 403);
        $user = User::findOrFail($userId);
        $this->assertCanManageUser($user);

        if (! $user->is_super_admin) {
            $user->forceFill([
                'is_admin' => true,
                'is_super_admin' => true,
                'auth_session_version' => $user->auth_session_version + 1,
                'remember_token' => Str::random(60),
            ])->save();
        }
        session()->flash('status', "{$user->name} is now a super admin.");
    }

    public function removeAdmin(int $userId): void
    {
        abort_unless(Auth::user()?->is_super_admin, 403);
        $user = User::findOrFail($userId);
        $this->assertCanManageUser($user, allowSelf: false);
        $this->assertNotLastSuperAdmin($user);
        $user->forceFill([
            'is_admin' => false,
            'is_super_admin' => false,
            'auth_session_version' => $user->auth_session_version + 1,
            'remember_token' => Str::random(60),
        ])->save();
        session()->flash('status', 'Admin status removed from ' . $user->name);
    }

    public function verifyBusiness(int $businessId, AdminUserPlanService $plans): void
    {
        $business = Business::findOrFail($businessId);
        abort_unless($business->is_claimed, 422, 'Approve an ownership claim before verifying this listing.');
        $business->update(['is_verified' => true]);
        $plans->applyComplimentaryPlanTo($business->user);
        session()->flash('status', 'Business verified successfully.');
    }

    public function unverifyBusiness(int $businessId): void
    {
        $business = Business::findOrFail($businessId);
        $business->update(['is_verified' => false]);
        session()->flash('status', 'Business verification removed.');
    }

    private function assertCanManageUser(User $user, bool $allowSelf = true): void
    {
        $actor = Auth::user();
        abort_unless($actor?->is_admin, 403);
        abort_if(! $allowSelf && $user->is($actor), 403);
        abort_if($user->is_super_admin && ! $actor->is_super_admin, 403);
        abort_if($user->is_admin && ! $actor->is_super_admin && ! $user->is($actor), 403);
    }

    private function assertNotLastSuperAdmin(User $user, bool $activeOnly = false): void
    {
        if (! $user->is_super_admin) {
            return;
        }

        $superAdmins = User::query()->where('is_super_admin', true);

        if ($activeOnly) {
            $superAdmins->where('is_active', true);
        }

        abort_if($superAdmins->count() <= 1, 403, 'At least one super admin must remain active.');
    }
}; ?>

<div class="min-h-screen bg-slate-50">
    <livewire:navigation />

    <div class="flex gap-0">
        <x-admin-menu :section="$section" :livewire="true" />

        {{-- Main Content --}}
        <main class="flex-1 px-4 py-10 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-6xl">
                {{-- Header --}}
                <div class="mb-8">
                    <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Admin Panel</p>
                    <a wire:navigate href="{{ route('admin.review-verifications.index') }}" class="mt-3 inline-block text-sm font-semibold text-amber-700 hover:underline lg:hidden">Review Verification</a>
                    <a wire:navigate href="{{ route('admin.business-claims.index') }}" class="mt-3 ml-4 inline-block text-sm font-semibold text-amber-700 hover:underline lg:hidden">Business Claims</a>
                    <a wire:navigate href="{{ route('admin.listing-reports.index') }}" class="mt-3 ml-4 inline-block text-sm font-semibold text-amber-700 hover:underline lg:hidden">Listing Reports</a>
                    <div class="mt-2 flex items-center justify-between">
                        <h1 class="font-serif text-3xl font-bold text-slate-900">
                            @if ($section === 'analytics') Analytics Dashboard @elseif ($section === 'businesses') Business Verification @else User Management @endif
                        </h1>
                    </div>
                </div>

                {{-- Analytics Section --}}
                @if ($section === 'analytics')
                    @php
                        $totalUsers = $this->getTotalUsers();
                        $listingFunnel = $this->getListingFunnel();
                    @endphp
                    {{-- Key Metrics --}}
                    <div class="mb-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Total Users</p>
                                    <p class="mt-2 text-3xl font-bold text-slate-900">{{ $totalUsers }}</p>
                                </div>
                                <div class="rounded-xl bg-blue-100 p-3 text-blue-600">
                                    <i class="fa-solid fa-users text-xl"></i>
                                </div>
                            </div>
                        </div>

                        @php $usersByPlan = $this->getUsersByPlan(); @endphp

                        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Free Plan</p>
                                    <p class="mt-2 text-3xl font-bold text-slate-900">{{ $usersByPlan['free'] }}</p>
                                </div>
                                <div class="rounded-xl bg-slate-100 p-3 text-slate-600">
                                    <i class="fa-solid fa-coins text-xl"></i>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Paid-plan access</p>
                                    <p class="mt-2 text-3xl font-bold text-slate-900">{{ $usersByPlan['standard'] + $usersByPlan['pro'] }}</p>
                                    <p class="mt-1 text-xs text-slate-500">Includes trials and complimentary plans</p>
                                </div>
                                <div class="rounded-xl bg-emerald-100 p-3 text-emerald-600">
                                    <i class="fa-solid fa-check-circle text-xl"></i>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Total Businesses</p>
                                    <p class="mt-2 text-3xl font-bold text-slate-900">{{ $listingFunnel['total'] }}</p>
                                </div>
                                <div class="rounded-xl bg-amber-100 p-3 text-amber-600">
                                    <i class="fa-solid fa-store text-xl"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <section class="mb-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="listing-funnel-heading">
                        <h2 id="listing-funnel-heading" class="text-lg font-bold text-slate-900">Business Listing Funnel</h2>
                        <p class="mt-1 text-sm text-slate-600">Current listing status across the directory.</p>
                        <dl class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            @foreach (['unclaimed' => 'Unclaimed', 'claimed' => 'Claimed', 'pending' => 'Awaiting verification', 'verified' => 'Verified'] as $status => $label)
                                <div class="rounded-xl bg-slate-50 p-4">
                                    <dt class="text-sm font-semibold text-slate-600">{{ $label }}</dt>
                                    <dd class="mt-2 text-2xl font-bold text-slate-900" data-listing-funnel="{{ $status }}">{{ number_format($listingFunnel[$status]) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        <div class="mt-5 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
                            <p class="text-sm text-slate-600">
                                <strong class="text-slate-900">Claimed share:</strong>
                                <span data-listing-funnel="claimed-share">{{ $listingFunnel['total'] > 0 ? number_format($listingFunnel['claimed'] / $listingFunnel['total'] * 100, 1).'%' : 'N/A' }}</span>
                                of all listings
                            </p>
                            <p class="text-sm text-slate-600">
                                <strong class="text-slate-900">Verified share:</strong>
                                <span data-listing-funnel="verified-share">{{ $listingFunnel['claimed'] > 0 ? number_format($listingFunnel['verified'] / $listingFunnel['claimed'] * 100, 1).'%' : 'N/A' }}</span>
                                of claimed listings
                            </p>
                        </div>
                        <p class="mt-4 text-xs leading-relaxed text-slate-500">Claimed includes both listings awaiting verification and verified listings. These are current-state shares, not historical claim or approval conversion rates.</p>
                    </section>

                    {{-- Plan Breakdown --}}
                    <div class="mb-8 grid gap-6 lg:grid-cols-2">
                        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                            <h3 class="mb-4 text-lg font-bold text-slate-900">Users by Plan</h3>
                            <div class="space-y-3">
                                <div class="flex items-center justify-between">
                                    <span class="text-sm text-slate-600">Free</span>
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 w-32 rounded-full bg-slate-200">
                                            <div class="h-full rounded-full bg-slate-400" @style(['width: ' . min(100, ($totalUsers > 0 ? ($usersByPlan['free'] / $totalUsers) * 100 : 0)) . '%'])></div>
                                        </div>
                                        <span class="w-12 text-right text-sm font-semibold text-slate-900">{{ $usersByPlan['free'] }}</span>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-sm text-slate-600">Standard</span>
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 w-32 rounded-full bg-blue-200">
                                            <div class="h-full rounded-full bg-blue-500" @style(['width: ' . min(100, ($totalUsers > 0 ? ($usersByPlan['standard'] / $totalUsers) * 100 : 0)) . '%'])></div>
                                        </div>
                                        <span class="w-12 text-right text-sm font-semibold text-slate-900">{{ $usersByPlan['standard'] }}</span>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-sm text-slate-600">Pro</span>
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 w-32 rounded-full bg-amber-200">
                                            <div class="h-full rounded-full bg-amber-500" @style(['width: ' . min(100, ($totalUsers > 0 ? ($usersByPlan['pro'] / $totalUsers) * 100 : 0)) . '%'])></div>
                                        </div>
                                        <span class="w-12 text-right text-sm font-semibold text-slate-900">{{ $usersByPlan['pro'] }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- New Users Trend --}}
                        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                            <div class="mb-4 flex items-center justify-between">
                                <h3 class="text-lg font-bold text-slate-900">New Users</h3>
                                <div class="flex gap-2">
                                    @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'year' => 'Year'] as $filter => $label)
                                        <button
                                            wire:click="setTimeFilter('{{ $filter }}')"
                                            class="rounded-lg px-2.5 py-1.5 text-xs font-medium transition {{ $timeFilter === $filter ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                                        >
                                            {{ $label }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                            <div class="space-y-2">
                                @php $trend = $this->getNewUsersTrend(); $maxValue = max($trend ?: [1]); @endphp
                                @forelse ($trend as $period => $count)
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs text-slate-600 w-16 truncate">{{ $period }}</span>
                                        <progress
                                            class="mx-2 h-2 flex-1 accent-emerald-500"
                                            value="{{ $count }}"
                                            max="{{ max($maxValue, 1) }}"
                                            aria-label="New users for {{ $period }}"
                                        ></progress>
                                        <span class="text-xs font-semibold text-slate-900 w-8 text-right">{{ $count }}</span>
                                    </div>
                                @empty
                                    <p class="text-sm text-slate-500">No new users in this period</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Business Verification Section --}}
                @if ($section === 'businesses')
                    @if (session('status'))
                        <x-toastr-message :message="session('status')" />
                    @endif

                    <div class="mb-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div class="flex flex-wrap items-end justify-between gap-4 mb-4">
                            <div class="flex-1">
                                <p class="text-sm font-semibold text-slate-700 mb-2">Business Management</p>
                                <p class="text-xs text-slate-500">Filter and manage business verification requests</p>
                            </div>
                        </div>
                        <form wire:submit="filterBusinesses" class="flex flex-wrap items-end gap-3">
                            <div>
                                <label for="status" class="mb-1 block text-xs font-semibold text-slate-700">Status</label>
                                <select id="status" wire:model.live="businessStatus" class="rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                                    <option value="pending">Pending</option>
                                    <option value="verified">Verified</option>
                                    <option value="all">All businesses</option>
                                </select>
                            </div>
                            <div class="min-w-52 flex-1">
                                <label for="search" class="mb-1 block text-xs font-semibold text-slate-700">Search business, location, or owner</label>
                                <input id="search" wire:model.live="businessSearch" type="search" maxlength="255" placeholder="Search..." class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                            </div>
                        </form>
                    </div>

                    <div class="space-y-4">
                        @forelse ($this->businesses as $business)
                            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <div class="flex flex-wrap items-start justify-between gap-4">
                                    <div>
                                        <h2 class="text-lg font-bold text-slate-900">{{ $business->name }}</h2>
                                        <p class="mt-1 text-sm text-slate-600">{{ $business->category }} &middot; {{ $business->location }}</p>
                                        <p class="mt-1 text-xs text-slate-500">Submitted {{ $business->created_at?->format('M j, Y') }} &middot; ID {{ $business->id }}</p>
                                    </div>
                                    <span class="rounded-full px-3 py-1 text-xs font-bold {{ $business->is_verified ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">
                                        {{ ! $business->is_claimed ? 'Unclaimed' : ($business->verificationExpired() ? 'Re-verification due' : ($business->is_verified ? 'Verified' : 'Pending')) }}
                                    </span>
                                </div>

                                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                                    <div><dt class="font-semibold text-slate-700">Owner</dt><dd class="wrap-break-word text-slate-600">{{ $business->user->name }} ({{ $business->user->email }})</dd></div>
                                    <div><dt class="font-semibold text-slate-700">Address</dt><dd class="wrap-break-word text-slate-600">{{ collect([$business->streetAddress(), $business->location, $business->zip])->filter()->implode(', ') }}</dd></div>
                                    <div><dt class="font-semibold text-slate-700">Phone</dt><dd class="wrap-break-word text-slate-600">{{ $business->phone ?? 'N/A' }}</dd></div>
                                    <div><dt class="font-semibold text-slate-700">Website</dt><dd class="wrap-break-word text-slate-600">{{ $business->website ?? 'N/A' }}</dd></div>
                                </dl>

                                @if (filled($business->description))
                                    <div class="mt-4 border-t border-slate-200 pt-4">
                                        <dt class="font-semibold text-slate-700 text-sm">Description</dt>
                                        <dd class="mt-1 text-sm text-slate-600 line-clamp-3">{{ $business->description }}</dd>
                                    </div>
                                @endif

                                <div class="mt-4 flex flex-wrap gap-2">
                                    @if (! $business->is_claimed)
                                        <a wire:navigate href="{{ route('admin.business-claims.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700">Review claims</a>
                                    @elseif (! $business->is_verified)
                                        <button
                                            wire:click="verifyBusiness({{ $business->id }})"
                                            data-toastr-confirm="Verify this business?"
                                            data-toastr-type="success"
                                            data-toastr-confirm-label="Verify business"
                                            class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-500 transition"
                                        >
                                            <i class="fa-solid fa-check mr-2"></i> Verify
                                        </button>
                                    @else
                                        <button
                                            wire:click="unverifyBusiness({{ $business->id }})"
                                            data-toastr-confirm="Remove verification?"
                                            data-toastr-type="danger"
                                            data-toastr-confirm-label="Remove verification"
                                            class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-bold text-white hover:bg-amber-500 transition"
                                        >
                                            <i class="fa-solid fa-times mr-2"></i> Unverify
                                        </button>
                                    @endif
                                </div>
                            </article>
                        @empty
                            <div class="rounded-2xl border border-slate-200 bg-white p-12 text-center">
                                <i class="fa-solid fa-inbox text-4xl text-slate-300 mb-4"></i>
                                <p class="text-slate-500">No businesses found matching your filters.</p>
                            </div>
                        @endforelse
                    </div>

                    {{ $this->businesses->links() }}
                @endif

                {{-- User Management Section --}}
                @if ($section === 'user-management')
                    @if (session('status'))
                        <x-toastr-message :message="session('status')" />
                    @endif

                    @php $activeUsersCount = $this->getActiveUsersCount(); @endphp
                    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-6" aria-label="Currently active users">
                        <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Logged-in users active in the last 5 minutes</h2>
                        @if ($activeUsersCount !== null)
                            <p class="mt-2 text-3xl font-bold text-slate-900" data-active-users-count>{{ $activeUsersCount }}</p>
                            <p class="mt-2 text-xs text-slate-500">Unique signed-in users, including administrators. Multiple sessions count once. Updates when this page refreshes.</p>
                        @else
                            <p class="mt-2 text-sm text-amber-700" role="status">Active user counts require database-backed sessions (SESSION_DRIVER=database).</p>
                        @endif
                    </section>

                    <div class="mb-6">
                        <button
                            wire:click="openAddUserModal"
                            class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-500 transition"
                        >
                            <i class="fa-solid fa-plus mr-2"></i> Add New User
                        </button>
                    </div>

                    {{-- Add User Modal --}}
                    @if ($showAddUserModal)
                        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
                            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-lg overflow-y-auto max-h-[90vh]">
                                <h2 class="text-xl font-bold text-slate-900 mb-4">Add New User</h2>
                                
                                <form wire:submit="saveAddUser" class="space-y-4">
                                    <div>
                                        <label for="add-name" class="block text-sm font-semibold text-slate-700 mb-1">Name</label>
                                        <input 
                                            id="add-name"
                                            type="text" 
                                            wire:model="newUserName"
                                            class="w-full rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                            required
                                        >
                                        @error('newUserName')
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label for="add-email" class="block text-sm font-semibold text-slate-700 mb-1">Email</label>
                                        <input 
                                            id="add-email"
                                            type="email" 
                                            wire:model="newUserEmail"
                                            class="w-full rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                            required
                                        >
                                        @error('newUserEmail')
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div class="border-b border-slate-200 pb-4">
                                        <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide mb-3">Password</p>
                                        
                                        <div>
                                            <label for="add-password" class="block text-sm font-semibold text-slate-700 mb-1">Password</label>
                                            <x-password-input
                                                id="add-password"
                                                wire:model="newUserPassword"
                                                placeholder="Minimum 8 characters"
                                                class="rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                                required
                                            />
                                            @error('newUserPassword')
                                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="add-password-confirm" class="block text-sm font-semibold text-slate-700 mb-1 mt-3">Confirm Password</label>
                                            <x-password-input
                                                id="add-password-confirm"
                                                wire:model="newUserPasswordConfirm"
                                                placeholder="Confirm password"
                                                class="rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                                required
                                            />
                                            @error('newUserPasswordConfirm')
                                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-3">
                                        <input 
                                            id="add-admin"
                                            type="checkbox" 
                                            wire:model="newUserIsAdmin"
                                            class="h-4 w-4 rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                                        >
                                        <label for="add-admin" class="text-sm font-semibold text-slate-700">Admin User</label>
                                    </div>

                                    <div class="flex gap-2 pt-4">
                                        <button
                                            type="button"
                                            wire:click="closeAddUserModal"
                                            class="flex-1 rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50 transition"
                                        >
                                            Cancel
                                        </button>
                                        <button
                                            type="submit"
                                            class="flex-1 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-500 transition"
                                        >
                                            Create User
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif

                    {{-- Edit User Modal --}}
                    @if ($editingUserId)
                        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
                            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-lg">
                                <h2 class="text-xl font-bold text-slate-900 mb-4">Edit User</h2>
                                
                                <form wire:submit="saveEditUser" class="space-y-4">
                                    <div class="border-b border-slate-200 pb-4">
                                        <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide mb-3">User Information</p>
                                        
                                        <div>
                                            <label for="edit-name" class="block text-sm font-semibold text-slate-700 mb-1">Name</label>
                                            <input 
                                                id="edit-name"
                                                type="text" 
                                                value="{{ $editingUserName }}"
                                                disabled
                                                class="w-full rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm bg-slate-50 text-slate-700 cursor-not-allowed"
                                            >
                                        </div>

                                        <div class="mt-3">
                                            <label for="edit-email" class="block text-sm font-semibold text-slate-700 mb-1">Email</label>
                                            <input 
                                                id="edit-email"
                                                type="email" 
                                                value="{{ $editingUserEmail }}"
                                                disabled
                                                class="w-full rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm bg-slate-50 text-slate-700 cursor-not-allowed"
                                            >
                                        </div>
                                    </div>

                                    <div class="border-b border-slate-200 pb-4">
                                        <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide mb-3">Change Password (Optional)</p>
                                        
                                        <div>
                                            <label for="edit-password" class="block text-sm font-semibold text-slate-700 mb-1">New Password</label>
                                            <x-password-input
                                                id="edit-password"
                                                wire:model="editingUserPassword"
                                                placeholder="Leave blank to keep current password"
                                                class="rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                            />
                                            @error('editingUserPassword')
                                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="edit-password-confirm" class="block text-sm font-semibold text-slate-700 mb-1 mt-3">Confirm Password</label>
                                            <x-password-input
                                                id="edit-password-confirm"
                                                wire:model="editingUserPasswordConfirm"
                                                placeholder="Confirm new password"
                                                class="rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                            />
                                            @error('editingUserPasswordConfirm')
                                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-3">
                                        <input 
                                            id="edit-admin"
                                            type="checkbox" 
                                            wire:model="editingUserIsAdmin"
                                            class="h-4 w-4 rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                                        >
                                        <label for="edit-admin" class="text-sm font-semibold text-slate-700">Admin User</label>
                                    </div>

                                    <div class="flex gap-2 pt-4">
                                        <button
                                            type="button"
                                            wire:click="cancelEditUser"
                                            class="flex-1 rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50 transition"
                                        >
                                            Cancel
                                        </button>
                                        <button
                                            type="submit"
                                            class="flex-1 rounded-lg bg-amber-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-amber-500 transition"
                                        >
                                            Save Changes
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif

                    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead>
                                    <tr class="border-b border-slate-200 bg-slate-50">
                                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase text-slate-700">Name</th>
                                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase text-slate-700">Email</th>
                                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase text-slate-700">Plan</th>
                                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase text-slate-700">Status</th>
                                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase text-slate-700">Joined</th>
                                        <th class="px-6 py-4 text-right text-xs font-semibold uppercase text-slate-700">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    @forelse ($this->users as $user)
                                        <tr class="hover:bg-slate-50 transition">
                                            <td class="px-6 py-4">
                                                <div class="flex items-center gap-3">
                                                    <div class="h-10 w-10 rounded-full bg-slate-200 flex items-center justify-center">
                                                        <i class="fa-solid fa-user text-slate-400"></i>
                                                    </div>
                                                    <div>
                                                        <p class="font-semibold text-slate-900">{{ $user->name }}</p>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-slate-600">{{ $user->email }}</td>
                                            <td class="px-6 py-4 text-sm">
                                                @php $userTier = SubscriptionGating::getOwnerTier($user); @endphp
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-800">
                                                    {{ SubscriptionGating::TIERS[$userTier]['name'] }}
                                                </span>
                                                @if (SubscriptionGating::complimentaryTier($user) !== SubscriptionGating::TIER_FREE)
                                                    <span class="mt-1 inline-flex items-center rounded-full bg-purple-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-purple-800">
                                                        Complimentary
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 text-sm">
                                                @if ($user->is_admin)
                                                    <span class="inline-flex items-center rounded-full bg-blue-100 px-3 py-1 text-xs font-bold text-blue-800">
                                                        <i class="fa-solid fa-crown mr-1"></i> Admin
                                                    </span>
                                                @elseif (!($user->is_active ?? true))
                                                    <span class="inline-flex items-center rounded-full bg-red-100 px-3 py-1 text-xs font-bold text-red-800">
                                                        <i class="fa-solid fa-circle-xmark mr-1"></i> Inactive
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center rounded-full bg-green-100 px-3 py-1 text-xs font-bold text-green-800">
                                                        <i class="fa-solid fa-circle-check mr-1"></i> Active
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 text-sm text-slate-600">{{ $user->created_at->format('M j, Y') }}</td>
                                            <td class="px-6 py-4 text-right">
                                                <div class="flex flex-nowrap gap-2 justify-end">
                                                    <button
                                                        type="button"
                                                        wire:click="openEditUserModal({{ $user->id }})"
                                                        title="Edit User"
                                                        class="rounded-lg bg-purple-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-purple-500 transition"
                                                    >
                                                        <i class="fa-solid fa-pen"></i>
                                                    </button>
                                                    @if (Auth::user()->is_super_admin)
                                                        @if (! $user->is_admin && SubscriptionGating::complimentaryTier($user) !== SubscriptionGating::TIER_FREE)
                                                            <button
                                                                type="button"
                                                                wire:click="removeUserTier({{ $user->id }})"
                                                                data-toastr-confirm="Remove {{ $user->name }}'s complimentary tier? Complimentary features and listing limits will revert to their paid plan, or Free if none. Paid subscriptions will not be changed."
                                                                data-toastr-type="warning"
                                                                data-toastr-confirm-label="Remove Tier"
                                                                class="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-red-500 transition"
                                                                title="Remove complimentary tier"
                                                            >
                                                                Remove Tier
                                                            </button>
                                                        @endif
                                                        @if ($userTier === SubscriptionGating::TIER_FREE)
                                                            <button
                                                                type="button"
                                                                wire:click="upgradeUserTier({{ $user->id }}, '{{ SubscriptionGating::TIER_STANDARD }}')"
                                                                data-toastr-confirm="Grant {{ $user->name }} complimentary Standard access?"
                                                                data-toastr-type="warning"
                                                                data-toastr-confirm-label="Grant Standard"
                                                                class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-blue-500 transition"
                                                                title="Upgrade to Standard"
                                                            >
                                                                Standard
                                                            </button>
                                                        @endif
                                                        @if ($userTier !== SubscriptionGating::TIER_PRO)
                                                            <button
                                                                type="button"
                                                                wire:click="upgradeUserTier({{ $user->id }}, '{{ SubscriptionGating::TIER_PRO }}')"
                                                                data-toastr-confirm="Grant {{ $user->name }} complimentary Pro access?"
                                                                data-toastr-type="warning"
                                                                data-toastr-confirm-label="Grant Pro"
                                                                class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-amber-500 transition"
                                                                title="Upgrade to Pro"
                                                            >
                                                                Pro
                                                            </button>
                                                        @endif
                                                    @endif
                                                    @if ($user->is_active ?? true)
                                                        <button
                                                            type="button"
                                                            wire:click="toggleUserStatus({{ $user->id }})"
                                                            data-toastr-confirm="Deactivate {{ $user->name }}? They will be signed out and cannot sign in until reactivated. Listings and subscriptions remain active."
                                                            data-toastr-type="warning"
                                                            data-toastr-confirm-label="Deactivate"
                                                            title="Deactivate"
                                                            class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-amber-500 transition"
                                                        >
                                                            <i class="fa-solid fa-ban"></i>
                                                        </button>
                                                    @else
                                                        <button
                                                            type="button"
                                                            wire:click="toggleUserStatus({{ $user->id }})"
                                                            data-toastr-confirm="Activate {{ $user->name }}?"
                                                            data-toastr-type="success"
                                                            data-toastr-confirm-label="Activate"
                                                            title="Activate"
                                                            class="rounded-lg bg-green-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-green-500 transition"
                                                        >
                                                            <i class="fa-solid fa-check"></i>
                                                        </button>
                                                    @endif
                                                    <button
                                                        type="button"
                                                        wire:click="deleteUser({{ $user->id }})"
                                                        data-toastr-confirm="Delete {{ $user->name }}? This cannot be undone."
                                                        data-toastr-type="danger"
                                                        data-toastr-confirm-label="Delete user"
                                                        title="Delete"
                                                        class="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-red-500 transition"
                                                    >
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="px-6 py-12 text-center">
                                                <i class="fa-solid fa-inbox text-4xl text-slate-300 mb-4 block"></i>
                                                <p class="text-slate-500">No non-admin users found.</p>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{ $this->users->links() }}

                    {{-- Admin Users Section --}}
                    <div class="mt-12">
                        <h2 class="text-2xl font-bold text-slate-900 mb-6">Current Admins</h2>
                        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead>
                                        <tr class="border-b border-slate-200 bg-slate-50">
                                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase text-slate-700">Name</th>
                                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase text-slate-700">Email</th>
                                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase text-slate-700">Level</th>
                                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase text-slate-700">Joined</th>
                                            <th class="px-6 py-4 text-right text-xs font-semibold uppercase text-slate-700">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200">
                                        @forelse (User::where('is_admin', true)->latest()->get() as $admin)
                                            <tr class="hover:bg-slate-50 transition">
                                                <td class="px-6 py-4">
                                                    <div class="flex items-center gap-3">
                                                        <div class="h-10 w-10 rounded-full {{ $admin->is_super_admin ? 'bg-purple-200' : 'bg-amber-200' }} flex items-center justify-center">
                                                            <i class="fa-solid {{ $admin->is_super_admin ? 'fa-crown' : 'fa-star' }} {{ $admin->is_super_admin ? 'text-purple-600' : 'text-amber-600' }}"></i>
                                                        </div>
                                                        <div>
                                                            <p class="font-semibold text-slate-900">{{ $admin->name }}</p>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 text-sm text-slate-600">{{ $admin->email }}</td>
                                                <td class="px-6 py-4 text-sm">
                                                    @if ($admin->is_super_admin)
                                                        <span class="inline-flex items-center rounded-full bg-purple-100 px-3 py-1 text-xs font-bold text-purple-800">
                                                            <i class="fa-solid fa-crown mr-1"></i> Super Admin
                                                        </span>
                                                    @else
                                                        <span class="inline-flex items-center rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">
                                                            <i class="fa-solid fa-star mr-1"></i> Admin
                                                        </span>
                                                    @endif
                                                </td>
                                                <td class="px-6 py-4 text-sm text-slate-600">{{ $admin->created_at->format('M j, Y') }}</td>
                                                <td class="px-6 py-4 text-right">
                                                    @if ($admin->id !== Auth::user()->id)
                                                        <div class="flex gap-2 justify-end">
                                                            @if (!$admin->is_super_admin && Auth::user()->is_super_admin)
                                                                <button
                                                                    wire:click="makeSuperAdmin({{ $admin->id }})"
                                                                    data-toastr-confirm="Promote {{ $admin->name }} to Super Admin?"
                                                                    data-toastr-type="warning"
                                                                    data-toastr-confirm-label="Promote admin"
                                                                    class="rounded-lg bg-purple-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-purple-500 transition"
                                                                    title="Make Super Admin"
                                                                >
                                                                    <i class="fa-solid fa-crown"></i>
                                                                </button>
                                                            @endif
                                                            @if (Auth::user()->is_super_admin)
                                                                <button
                                                                    wire:click="removeAdmin({{ $admin->id }})"
                                                                    data-toastr-confirm="Remove admin from {{ $admin->name }}?"
                                                                    data-toastr-type="danger"
                                                                    data-toastr-confirm-label="Remove admin"
                                                                    class="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-red-500 transition"
                                                                    title="Remove Admin"
                                                                >
                                                                    <i class="fa-solid fa-times mr-1"></i> Remove
                                                                </button>
                                                            @endif
                                                        </div>
                                                    @else
                                                        <span class="text-xs text-slate-500 font-semibold">You</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="px-6 py-12 text-center">
                                                    <p class="text-slate-500">No admins found.</p>
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </main>

        <livewire:add-business-modal />
    </div>
</div>
