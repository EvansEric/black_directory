@component('layouts.app', ['title' => 'Business claims | Noir Directory'])
    <livewire:navigation />
    <div class="flex grow">
        <x-admin-menu section="claims" />
    <main class="mx-auto min-w-0 w-full max-w-5xl grow px-4 py-10 sm:px-6">
        <nav class="mb-5 flex flex-wrap gap-2 lg:hidden" aria-label="Admin menu">
            <a wire:navigate href="{{ route('admin.dashboard', ['section' => 'analytics']) }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700">Analytics</a>
            <a wire:navigate href="{{ route('admin.dashboard', ['section' => 'businesses']) }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700">Business Verification</a>
            <a wire:navigate href="{{ route('admin.review-verifications.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700">Review Verification</a>
            <span class="rounded-lg bg-amber-100 px-3 py-2 text-xs font-bold text-amber-900" aria-current="page">Business Claims</span>
            <a wire:navigate href="{{ route('admin.dashboard', ['section' => 'user-management']) }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700">User Management</a>
        </nav>
        <h1 class="font-serif text-3xl font-bold text-slate-900">Business claim requests</h1>
        <p class="mt-2 text-sm text-slate-600">Independently verify ownership before approving a transfer.</p>
        @if (session('status')) <p class="mt-4 text-sm text-emerald-700">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p role="alert" class="mt-4 text-sm text-red-700">{{ $errors->first() }}</p> @endif
        <div class="mt-6 space-y-4">
            @forelse ($claims as $claim)
                <article class="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 class="font-bold text-slate-900">{{ $claim->business->name }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $claim->user->name }} ({{ $claim->user->email }})</p>
                    <p class="mt-3 whitespace-pre-line text-sm text-slate-700">{{ $claim->message }}</p>
                    <form method="POST" action="{{ route('admin.business-claims.update', $claim) }}" class="mt-4 flex gap-2">
                        @csrf @method('PATCH')
                        <button name="decision" value="approve" class="rounded-xl bg-emerald-700 px-4 py-2 text-sm font-bold text-white">Approve claim</button>
                        <button name="decision" value="reject" class="rounded-xl bg-slate-700 px-4 py-2 text-sm font-bold text-white">Reject</button>
                    </form>
                </article>
            @empty
                <p class="text-sm text-slate-600">No pending claim requests.</p>
            @endforelse
        </div>
        <div class="mt-6">{{ $claims->links() }}</div>
    </main>
    </div>
    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
@endcomponent
