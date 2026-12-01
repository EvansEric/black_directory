<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\BusinessVCardGenerator;
use App\Services\QrCodeGenerator;
use Illuminate\View\View;

class BusinessCardController extends Controller
{
    public function __invoke(
        Business $business,
        BusinessVCardGenerator $vCardGenerator,
        QrCodeGenerator $qrCodeGenerator,
    ): View {
        abort_unless($business->is_verified && $business->canAccessVCard(), 404);

        $business->load('user');

        return view('businesses.card', [
            'business' => $business,
            'vCardQrCode' => $qrCodeGenerator->svgContent($vCardGenerator->generate($business), 480),
        ]);
    }
}
