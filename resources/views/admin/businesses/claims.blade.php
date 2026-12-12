@component('layouts.app', ['title' => 'Business claims | Noir Directory'])
    <livewire:navigation />
    <main class="mx-auto w-full max-w-5xl grow px-4 py-10">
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
    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
@endcomponent
