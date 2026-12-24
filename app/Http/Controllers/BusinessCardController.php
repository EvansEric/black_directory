<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\BusinessAnalytics;
use App\Services\BusinessVCardGenerator;
use App\Services\QrCodeGenerator;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BusinessCardController extends Controller
{
    public function __invoke(
        Business $business,
        BusinessVCardGenerator $vCardGenerator,
        QrCodeGenerator $qrCodeGenerator,
        Request $request,
        BusinessAnalytics $analytics,
    ): View {
        abort_unless($business->is_verified && $business->canAccessVCard(), 404);

        $business->load('user')->loadCount('reviews')->loadAvg('reviews', 'rating');
        $analytics->record($business, 'profile_views', $request);

        return view('businesses.card', [
            'business' => $business,
            'vCardQrCode' => $qrCodeGenerator->svgContent($vCardGenerator->generate($business), 480),
        ]);
    }
}
