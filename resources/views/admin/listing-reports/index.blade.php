@component('layouts.app', ['title' => 'Listing reports | Noir Directory'])
    <livewire:navigation />
    <div class="flex grow">
        <x-admin-menu section="reports" />
        <main class="mx-auto min-w-0 w-full max-w-5xl grow px-4 py-10 sm:px-6">
            <nav class="mb-5 flex flex-wrap gap-2 lg:hidden" aria-label="Admin menu">
                <a wire:navigate href="{{ route('admin.dashboard') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700">Dashboard</a>
                <a wire:navigate href="{{ route('admin.business-claims.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700">Business Claims</a>
                <a wire:navigate href="{{ route('admin.review-verifications.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700">Review Verification</a>
                <span class="rounded-lg bg-amber-100 px-3 py-2 text-xs font-bold text-amber-900" aria-current="page">Listing Reports</span>
            </nav>
            <h1 class="font-serif text-3xl font-bold text-slate-900">Listing reports</h1>
            <p class="mt-2 text-sm text-slate-600">Review each report independently. Closing a report does not change or hide its listing.</p>
            @if (session('status')) <p class="mt-4 text-sm text-emerald-700">{{ session('status') }}</p> @endif
            @if ($errors->any()) <p role="alert" class="mt-4 text-sm text-red-700">{{ $errors->first() }}</p> @endif
            <div class="mt-6 space-y-4">
                @forelse ($reports as $report)
                    <article class="rounded-2xl border border-slate-200 bg-white p-5">
                        <h2 class="font-bold text-slate-900">{{ $report->business->name }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ str($report->reason)->replace('_', ' ')->ucfirst() }} &middot; {{ $report->created_at->format('M j, Y') }} &middot; {{ $report->reporter?->name ?? 'Anonymous' }}</p>
                        @if ($report->details)
                            <p class="mt-3 whitespace-pre-line break-words text-sm text-slate-700">{{ $report->details }}</p>
                        @endif
                        <a wire:navigate href="{{ route('admin.businesses.index', ['status' => 'all', 'search' => $report->business->name]) }}" class="mt-3 inline-block text-sm font-semibold text-amber-700 hover:underline">Review listing</a>
                        <form method="POST" action="{{ route('admin.listing-reports.update', $report) }}" class="mt-4 flex flex-wrap gap-2">
                            @csrf
                            @method('PATCH')
                            <button name="decision" value="resolved" class="rounded-xl bg-emerald-700 px-4 py-2 text-sm font-bold text-white">Mark resolved</button>
                            <button name="decision" value="dismissed" class="rounded-xl bg-slate-700 px-4 py-2 text-sm font-bold text-white">Dismiss report</button>
                        </form>
                    </article>
                @empty
                    <p class="text-sm text-slate-600">No pending listing reports.</p>
                @endforelse
            </div>
            <div class="mt-6">{{ $reports->links() }}</div>
        </main>
    </div>
    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
@endcomponent
