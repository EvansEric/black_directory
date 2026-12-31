<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\UserBusinessCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SavedCollectionController extends Controller
{
    public function index(Request $request): View
    {
        return view('saved-collections.index', [
            'collections' => $request->user()->savedCollections()->with('businesses:id,name,slug,is_verified,is_seeded')->latest()->get(),
            'favorites' => $request->user()->savedBusinesses()->publiclyVisible()->orderBy('name')->get(),
            'searches' => $request->user()->savedSearches()->latest()->get(),
            'activities' => $request->user()->activities()->with('business:id,name,slug,is_verified,is_seeded')
                ->where('created_at', '>=', now()->subDays(90))->latest()->limit(100)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $request->user()->savedCollections()->create(['name' => trim($data['name'])]);

        return back()->with('status', 'Collection created.');
    }

    public function add(Request $request, UserBusinessCollection $collection): RedirectResponse
    {
        $this->authorizeOwner($request, $collection);
        $data = $request->validate(['business_id' => ['required', 'integer']]);
        $business = $request->user()->savedBusinesses()->publiclyVisible()->whereKey($data['business_id'])->firstOrFail();
        $collection->businesses()->syncWithoutDetaching([$business->id]);

        return back()->with('status', 'Business added to collection.');
    }

    public function rename(Request $request, UserBusinessCollection $collection): RedirectResponse
    {
        $this->authorizeOwner($request, $collection);
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $collection->update(['name' => trim($data['name'])]);

        return back()->with('status', 'Collection renamed.');
    }

    public function remove(Request $request, UserBusinessCollection $collection, Business $business): RedirectResponse
    {
        $this->authorizeOwner($request, $collection);
        $collection->businesses()->detach($business->id);

        return back()->with('status', 'Business removed from collection.');
    }

    public function sharing(Request $request, UserBusinessCollection $collection): RedirectResponse
    {
        $this->authorizeOwner($request, $collection);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $collection->forceFill([
            'share_token' => $data['enabled'] ? ($collection->share_token ?? Str::random(64)) : null,
        ])->save();

        return back()->with('status', $data['enabled'] ? 'Sharing enabled. Anyone with the link can see this collection.' : 'Sharing disabled.');
    }

    public function destroy(Request $request, UserBusinessCollection $collection): RedirectResponse
    {
        $this->authorizeOwner($request, $collection);
        $collection->delete();

        return back()->with('status', 'Collection deleted.');
    }

    public function shared(string $token): Response
    {
        $collection = UserBusinessCollection::query()->where('share_token', $token)->firstOrFail();
        $collection->load(['businesses' => fn ($query) => $query->publiclyVisible()->orderBy('name')]);

        return response()->view('saved-collections.shared', ['collection' => $collection])
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function authorizeOwner(Request $request, UserBusinessCollection $collection): void
    {
        abort_unless($collection->user_id === $request->user()->id, 404);
    }
}
