<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\SavedSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SavedSearchController extends Controller
{
    public function show(Request $request, SavedSearch $search): View
    {
        abort_unless($search->user_id === $request->user()->id, 404);

        return view('saved-collections.search', [
            'search' => $search,
            'businesses' => $search->matchingBusinesses()->orderBy('name')->paginate(15),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(Business::CATEGORIES)],
            'alerts_enabled' => ['sometimes', 'boolean'],
        ]);
        $data['alerts_enabled'] = $request->boolean('alerts_enabled');
        $data['last_checked_at'] = now();
        $request->user()->savedSearches()->create($data);

        return back()->with('status', 'Search saved. Weekly alerts are sent only when enabled and your email is verified.');
    }

    public function alerts(Request $request, SavedSearch $search): RedirectResponse
    {
        abort_unless($search->user_id === $request->user()->id, 404);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $search->update(['alerts_enabled' => $data['enabled'], 'last_checked_at' => now()]);

        return back()->with('status', $data['enabled'] ? 'Weekly alerts enabled.' : 'Weekly alerts disabled.');
    }

    public function destroy(Request $request, SavedSearch $search): RedirectResponse
    {
        abort_unless($search->user_id === $request->user()->id, 404);
        $search->delete();

        return back()->with('status', 'Saved search deleted.');
    }
}
