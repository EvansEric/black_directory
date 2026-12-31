<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ListingReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ListingReportController extends Controller
{
    public function index(): View
    {
        return view('admin.listing-reports.index', [
            'reports' => ListingReport::query()
                ->where('status', 'pending')
                ->with(['business:id,name,slug', 'reporter:id,name'])
                ->oldest()->orderBy('id')->paginate(15),
        ]);
    }

    public function update(Request $request, ListingReport $report): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['resolved', 'dismissed'])],
        ]);

        $updated = ListingReport::query()
            ->whereKey($report->id)
            ->where('status', 'pending')
            ->update([
                'status' => $data['decision'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

        abort_unless($updated === 1, 409, 'This report has already been reviewed.');

        return redirect()->route('admin.listing-reports.index')->with('status', 'Report decision saved. The listing was not changed.');
    }
}
