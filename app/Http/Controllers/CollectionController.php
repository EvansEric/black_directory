<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class CollectionController extends Controller
{
    public function __invoke(string $slug): View
    {
        $collection = config('collections')[$slug] ?? null;
        abort_unless(is_array($collection), 404);

        return view('collections.show', compact('collection', 'slug'));
    }
}
