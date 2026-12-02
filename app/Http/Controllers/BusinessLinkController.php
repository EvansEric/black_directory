<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\CustomPageContent;
use App\Services\CustomPageSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BusinessLinkController extends Controller
{
    /**
     * Standard listings redirect to their website; Pro listings render their custom page.
     */
    public function __invoke(
        string $slug,
        CustomPageContent $content,
        CustomPageSanitizer $sanitizer,
    ): RedirectResponse|View {
        $business = Business::query()->where('custom_slug', $slug)->where('is_verified', true)->first();

        abort_unless($business && $business->canAccessCustomUrl(), 404);

        if ($business->canAccessCustomPage()) {
            $page = $content->forBusiness($business);
            $page['custom_html'] = $sanitizer->sanitize((string) $page['custom_html']);
            $business->loadCount('reviews')->loadAvg('reviews', 'rating');

            return view('businesses.custom-page', [
                'business' => $business,
                'page' => $page,
            ]);
        }

        abort_unless(filled($business->website), 404);

        return redirect()->away($business->website);
    }
}
