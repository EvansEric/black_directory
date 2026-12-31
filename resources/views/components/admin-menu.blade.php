@props(['section' => null, 'livewire' => false])

<aside class="hidden w-64 shrink-0 border-r border-slate-200 bg-white lg:block" data-admin-menu>
    <nav class="space-y-2 p-6" aria-label="Admin menu">
        <p class="mb-4 text-xs font-bold uppercase tracking-wider text-slate-400">Admin Menu</p>

        @if ($livewire)
            <button wire:click="setSection('analytics')" class="w-full rounded-xl px-4 py-2.5 text-left text-sm font-medium transition {{ $section === 'analytics' ? 'bg-amber-100 text-amber-900' : 'text-slate-700 hover:bg-slate-100' }}">
                <i class="fa-solid fa-chart-line mr-2"></i> Analytics
            </button>
            <button wire:click="setSection('businesses')" class="w-full whitespace-nowrap rounded-xl px-4 py-2.5 text-left text-sm font-medium transition {{ $section === 'businesses' ? 'bg-amber-100 text-amber-900' : 'text-slate-700 hover:bg-slate-100' }}">
                <i class="fa-solid fa-shield-halved mr-2"></i> Business Verification
            </button>
        @else
            <a wire:navigate href="{{ route('admin.dashboard', ['section' => 'analytics']) }}" class="block w-full rounded-xl px-4 py-2.5 text-left text-sm font-medium text-slate-700 transition hover:bg-slate-100">
                <i class="fa-solid fa-chart-line mr-2"></i> Analytics
            </a>
            <a wire:navigate href="{{ route('admin.dashboard', ['section' => 'businesses']) }}" class="block w-full whitespace-nowrap rounded-xl px-4 py-2.5 text-left text-sm font-medium text-slate-700 transition hover:bg-slate-100">
                <i class="fa-solid fa-shield-halved mr-2"></i> Business Verification
            </a>
        @endif

        <a wire:navigate href="{{ route('admin.review-verifications.index') }}" class="block w-full rounded-xl px-4 py-2.5 text-left text-sm font-medium transition {{ $section === 'reviews' ? 'bg-amber-100 font-semibold text-amber-900' : 'text-slate-700 hover:bg-slate-100' }}" @if ($section === 'reviews') aria-current="page" @endif>
            <i class="fa-solid fa-star mr-2"></i> Review Verification
        </a>
        <a wire:navigate href="{{ route('admin.business-claims.index') }}" class="block rounded-xl px-4 py-2.5 text-sm font-medium transition {{ $section === 'claims' ? 'bg-amber-100 font-semibold text-amber-900' : 'text-slate-700 hover:bg-slate-100' }}" @if ($section === 'claims') aria-current="page" @endif>
            <i class="fa-solid fa-store mr-2"></i> Business Claims
        </a>
        <a wire:navigate href="{{ route('admin.listing-reports.index') }}" class="block rounded-xl px-4 py-2.5 text-sm font-medium transition {{ $section === 'reports' ? 'bg-amber-100 font-semibold text-amber-900' : 'text-slate-700 hover:bg-slate-100' }}" @if ($section === 'reports') aria-current="page" @endif>
            <i class="fa-solid fa-flag mr-2"></i> Listing Reports
        </a>

        @if ($livewire)
            <button wire:click="setSection('user-management')" class="w-full rounded-xl px-4 py-2.5 text-left text-sm font-medium transition {{ $section === 'user-management' ? 'bg-amber-100 text-amber-900' : 'text-slate-700 hover:bg-slate-100' }}">
                <i class="fa-solid fa-users-gear mr-2"></i> User Management
            </button>
        @else
            <a wire:navigate href="{{ route('admin.dashboard', ['section' => 'user-management']) }}" class="block w-full rounded-xl px-4 py-2.5 text-left text-sm font-medium text-slate-700 transition hover:bg-slate-100">
                <i class="fa-solid fa-users-gear mr-2"></i> User Management
            </a>
        @endif
    </nav>
</aside>
