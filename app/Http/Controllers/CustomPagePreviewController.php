<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\CustomPageAssets;
use App\Services\CustomPageContent;
use App\Services\CustomPageSanitizer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomPagePreviewController extends Controller
{
    public function show(Request $request, Business $business, CustomPageContent $content, CustomPageSanitizer $sanitizer): Response
    {
        abort_unless($business->canEditCustomPage($request->user()), 403);

        $page = $content->forDraft($business);
        $page['custom_html'] = $sanitizer->sanitize((string) $page['custom_html']);
        $business->loadCount('reviews')->loadAvg('reviews', 'rating');

        return response()->view('businesses.custom-page', [
            'business' => $business,
            'page' => $page,
            'isDraftPreview' => true,
        ])->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Content-Security-Policy', "frame-ancestors 'self'");
    }

    public function asset(Request $request, Business $business, string $type, string $file, CustomPageAssets $assets): StreamedResponse
    {
        abort_unless($business->canEditCustomPage($request->user()), 403);

        $path = "businesses/custom-pages/{$business->id}/draft/{$type}/{$file}";
        abort_unless(
            $assets->isDraftPath($business, $path)
                && in_array($path, $assets->paths($business->custom_page_draft), true),
            404,
        );

        $disk = Storage::disk($assets->draftDisk());
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
