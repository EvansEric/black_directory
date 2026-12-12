<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\QrCodeGenerator;
use Illuminate\Http\Response;

class BusinessPromoQrController extends Controller
{
    public function __invoke(Business $business, QrCodeGenerator $qr): Response
    {
        abort_unless($business->is_claimed && $business->is_verified, 404);
        $svg = $qr->svg(route('businesses.show', $business), 600);
        abort_if($svg === null, 500, 'Unable to generate a profile QR code.');

        return response($svg)->header('Content-Type', 'image/svg+xml')
            ->header('Content-Disposition', 'attachment; filename="noir-directory-'.$business->slug.'-qr.svg"');
    }
}
