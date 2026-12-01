<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\BusinessVCardGenerator;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class BusinessVCardController extends Controller
{
    public function __invoke(Business $business, BusinessVCardGenerator $generator): Response
    {
        abort_unless($business->is_verified && $business->canAccessVCard(), 404);

        return response($generator->generate($business), 200, [
            'Content-Type' => 'text/vcard; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.(Str::slug($business->name) ?: 'business').'.vcf"',
        ]);
    }
}
