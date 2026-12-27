@component('layouts.app', ['title' => 'Pro Analytics | '.$business->name])
    <livewire:navigation />
    <main class="mx-auto w-full max-w-5xl grow px-4 py-10 sm:px-6 lg:px-8" data-business-analytics-dashboard>
        <a wire:navigate href="{{ route('profile') }}" class="text-sm font-semibold text-amber-700 hover:underline">
            <i class="fa-solid fa-arrow-left mr-1" aria-hidden="true"></i> Your business listings
        </a>
        <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Pro Analytics</p>
                <h1 class="mt-2 break-words font-serif text-3xl font-bold text-slate-900">{{ $business->name }}</h1>
                <p class="mt-2 text-sm text-slate-600">See how visitors engage with your listing.</p>
            </div>
            <div class="shrink-0 text-sm text-slate-500">
                <p class="font-semibold text-slate-700">Last 30 days</p>
                <p>{{ $startsAt->format('M j, Y') }} &ndash; {{ $endsAt->format('M j, Y') }}</p>
            </div>
        </div>

        <dl class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($metrics as $metric => $label)
                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" data-analytics-metric="{{ $metric }}">
                    <dt class="text-sm font-semibold text-slate-600">{{ $label }}</dt>
                    <dd class="mt-3 text-4xl font-bold text-slate-900" data-analytics-value>{{ number_format($totals[$metric]) }}</dd>
                </div>
            @endforeach
        </dl>

        @if (array_sum($totals) === 0)
            <section class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-white p-6">
                <h2 class="font-bold text-slate-900">Your analytics start here</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">No engagement has been recorded in this period yet. Share your profile link to help visitors discover your business. Tracking begins with this feature while your verified listing has Pro access; earlier activity is not backfilled.</p>
                <a wire:navigate href="{{ route('businesses.show', $business) }}" class="mt-4 inline-block text-sm font-bold text-amber-700 hover:underline">View your public profile</a>
            </section>
        @endif

        <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6">
            <h2 class="font-bold text-slate-900">What these numbers mean</h2>
            <ul class="mt-3 space-y-3 text-sm leading-relaxed text-slate-600">
                <li><strong class="text-slate-700">Profile views:</strong> Visits to your profile, detail modal, custom page, or virtual business card. Counted once per browser session per business per day.</li>
                <li><strong class="text-slate-700">Website clicks:</strong> Clicks through to your business website, not visits between your Noir Directory pages.</li>
                <li><strong class="text-slate-700">Call-button clicks:</strong> Clicks on a phone link. These do not confirm a completed call.</li>
                <li><strong class="text-slate-700">New saves:</strong> Times visitors saved your business during this period. Unsaving does not subtract from this total; saving again counts as another save.</li>
            </ul>
            <p class="mt-4 border-t border-slate-100 pt-4 text-xs leading-relaxed text-slate-500">These are engagement counts, not unique customers, bookings, or sales. Your own activity, admin activity, and identified bots are excluded. Only activity from visitors who allow analytics is counted. Browser restrictions can prevent click tracking. Totals use {{ config('app.timezone') }} calendar dates, including today. Only daily business totals are stored in analytics, not visitor names, email addresses, or IP addresses.</p>
        </section>
    </main>
    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
@endcomponent
