<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DirectoryLandingController extends Controller
{
    public function __invoke(string $category, string $city): View
    {
        $resolvedCategory = collect(Business::CATEGORIES)
            ->first(fn (string $value): bool => Str::slug($value) === $category);
        abort_unless($resolvedCategory !== null, 404);

        $resolvedCity = Business::query()
            ->publiclyVisible()
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->get(['city'])
            ->pluck('city')
            ->unique()
            ->first(fn (string $value): bool => Str::slug($value) === $city);
        abort_unless($resolvedCity !== null, 404);

        return view('directory.landing', [
            'category' => $resolvedCategory,
            'city' => $resolvedCity,
        ]);
    }
}
