<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BusinessProfileController extends Controller
{
    public function __invoke(Request $request, Business $business): View|RedirectResponse
    {
        abort_unless($business->is_verified || ! $business->is_claimed, 404);

        if (ctype_digit(basename($request->path()))) {
            return redirect()->route('businesses.show', $business, 301);
        }

        $business->load('user')->loadCount('reviews')->loadAvg('reviews', 'rating');

        return view('businesses.show', ['business' => $business]);
    }
}
