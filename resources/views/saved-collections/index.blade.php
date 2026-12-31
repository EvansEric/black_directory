@component('layouts.app', ['title' => 'Saved collections | Noir Directory'])
    <livewire:navigation />
    <main class="mx-auto w-full max-w-4xl grow px-4 py-10 sm:px-6">
        <h1 class="font-serif text-3xl font-bold text-slate-900">Saved collections</h1>
        <p class="mt-2 text-sm text-slate-600">Organize businesses you have saved. Collections are private unless you enable an unlisted link.</p>
        @if (session('status')) <p class="mt-4 text-sm text-emerald-700" role="status">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p class="mt-4 text-sm text-red-700" role="alert">{{ $errors->first() }}</p> @endif
        <form method="POST" action="{{ route('saved-collections.store') }}" class="mt-6 flex flex-wrap items-end gap-3">
            @csrf
            <div class="grow">
                <label for="collection-name" class="block text-sm font-semibold text-slate-700">New collection</label>
                <input id="collection-name" name="name" required maxlength="100" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2">
            </div>
            <button class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white">Create collection</button>
        </form>

        <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-5">
            <h2 class="text-xl font-bold text-slate-900">Saved searches</h2>
            <p class="mt-2 text-sm text-slate-600">Save a keyword, location text, and category. Location matches listing text, not a distance radius. Weekly email alerts are optional and require a verified email address.</p>
            <form method="POST" action="{{ route('saved-searches.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                @csrf
                <label class="text-sm font-semibold text-slate-700">Search name
                    <input name="name" required maxlength="100" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
                </label>
                <label class="text-sm font-semibold text-slate-700">Keyword
                    <input name="search" maxlength="100" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
                </label>
                <label class="text-sm font-semibold text-slate-700">Location text
                    <input name="location" maxlength="100" placeholder="City, state, address or ZIP" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
                </label>
                <label class="text-sm font-semibold text-slate-700">Category
                    <select name="category" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
                        <option value="">All categories</option>
                        @foreach (\App\Models\Business::CATEGORIES as $category)
                            <option value="{{ $category }}">{{ $category }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm text-slate-700 sm:col-span-2"><input type="checkbox" name="alerts_enabled" value="1"> Email me weekly when new listings match</label>
                <div><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Save search</button></div>
            </form>
            <div class="mt-5 space-y-3">
                @forelse ($searches as $search)
                    <div class="rounded-xl bg-slate-50 p-4">
                        <a wire:navigate class="font-semibold text-amber-700 hover:underline" href="{{ route('saved-searches.show', $search) }}">{{ $search->name }}</a>
                        <p class="mt-1 text-xs text-slate-600">{{ collect([$search->search, $search->location, $search->category])->filter()->implode(' · ') ?: 'All listings' }} &middot; Alerts {{ $search->alerts_enabled ? 'on' : 'off' }}</p>
                        <div class="mt-2 flex flex-wrap gap-4">
                            <form method="POST" action="{{ route('saved-searches.alerts', $search) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="enabled" value="{{ $search->alerts_enabled ? '0' : '1' }}">
                                <button class="text-sm font-semibold text-amber-700 hover:underline">{{ $search->alerts_enabled ? 'Turn off alerts' : 'Turn on weekly alerts' }}</button>
                            </form>
                            <form method="POST" action="{{ route('saved-searches.destroy', $search) }}">
                                @csrf @method('DELETE')
                                <button class="text-sm font-semibold text-red-700 hover:underline">Delete search</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-600">No saved searches yet.</p>
                @endforelse
            </div>
        </section>

        <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-5">
            <h2 class="text-xl font-bold text-slate-900">Recent activity</h2>
            <p class="mt-2 text-sm text-slate-600">Your saves and reviews from the last 90 days. Browsing is not recorded here.</p>
            <ul class="mt-4 space-y-2 text-sm text-slate-700">
                @forelse ($activities as $activity)
                    <li>
                        {{ ucfirst($activity->action) }}
                        @if ($activity->business?->isPubliclyVisible())
                            <a wire:navigate class="text-amber-700 hover:underline" href="{{ route('businesses.show', $activity->business) }}">{{ $activity->business->name }}</a>
                        @else
                            a listing no longer available
                        @endif
                        <span class="text-slate-500">&middot; {{ $activity->created_at->format('M j, Y') }}</span>
                    </li>
                @empty
                    <li>No recent activity.</li>
                @endforelse
            </ul>
        </section>

        <div class="mt-8 space-y-5">
            @forelse ($collections as $collection)
                <section class="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 class="text-xl font-bold text-slate-900">{{ $collection->name }}</h2>
                    <form method="POST" action="{{ route('saved-collections.rename', $collection) }}" class="mt-3 flex flex-wrap items-end gap-2">
                        @csrf @method('PATCH')
                        <label class="text-xs font-semibold text-slate-700">Rename collection
                            <input name="name" required maxlength="100" value="{{ $collection->name }}" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal">
                        </label>
                        <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700">Rename</button>
                    </form>
                    <ul class="mt-3 space-y-2 text-sm">
                        @forelse ($collection->businesses as $business)
                            <li class="flex flex-wrap items-center justify-between gap-2">
                                @if ($business->isPubliclyVisible())
                                    <a wire:navigate href="{{ route('businesses.show', $business) }}" class="font-semibold text-amber-700 hover:underline">{{ $business->name }}</a>
                                @else
                                    <span class="text-slate-600">Listing no longer public</span>
                                @endif
                                <form method="POST" action="{{ route('saved-collections.remove', [$collection, $business->id]) }}">
                                    @csrf @method('DELETE')
                                    <button class="text-red-700 hover:underline" aria-label="Remove listing from {{ $collection->name }}">Remove</button>
                                </form>
                            </li>
                        @empty
                            <li class="text-slate-600">No public businesses in this collection yet.</li>
                        @endforelse
                    </ul>
                    @if ($favorites->isNotEmpty())
                        <form method="POST" action="{{ route('saved-collections.add', $collection) }}" class="mt-4 flex flex-wrap items-end gap-2">
                            @csrf
                            <div>
                                <label for="business-{{ $collection->id }}" class="block text-xs font-semibold text-slate-700">Add a saved business</label>
                                <select id="business-{{ $collection->id }}" name="business_id" class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                    @foreach ($favorites as $business)
                                        <option value="{{ $business->id }}">{{ $business->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white">Add</button>
                        </form>
                    @else
                        <p class="mt-4 text-sm text-slate-600">Save businesses in the directory before adding them here.</p>
                    @endif
                    <div class="mt-5 border-t border-slate-100 pt-4">
                        @if ($collection->share_token)
                            <p class="break-all text-sm text-slate-600">Anyone with this link can see this collection: <a class="text-amber-700 underline" href="{{ route('saved-collections.shared', $collection->share_token) }}">{{ route('saved-collections.shared', $collection->share_token) }}</a></p>
                        @else
                            <p class="text-sm text-slate-600">Private: only you can see this collection.</p>
                        @endif
                        <div class="mt-3 flex flex-wrap gap-4">
                            <form method="POST" action="{{ route('saved-collections.sharing', $collection) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="enabled" value="{{ $collection->share_token ? '0' : '1' }}">
                                <button class="text-sm font-semibold text-amber-700 hover:underline">{{ $collection->share_token ? 'Disable sharing' : 'Create unlisted share link' }}</button>
                            </form>
                            <form method="POST" action="{{ route('saved-collections.destroy', $collection) }}">
                                @csrf @method('DELETE')
                                <button class="text-sm font-semibold text-red-700 hover:underline" data-toastr-confirm="Delete this collection?" data-toastr-type="danger" data-toastr-confirm-label="Delete">Delete collection</button>
                            </form>
                        </div>
                    </div>
                </section>
            @empty
                <p class="text-sm text-slate-600">You have no collections yet.</p>
            @endforelse
        </div>
    </main>
    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
@endcomponent
