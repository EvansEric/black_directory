<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Shared collection | Noir Directory</title>
    <style>
        body { margin: 0; background: #f8fafc; color: #0f172a; font-family: system-ui, sans-serif; }
        main { max-width: 56rem; margin: auto; padding: 3rem 1rem; }
        h1 { font-family: Georgia, serif; font-size: 2rem; }
        article { background: white; border: 1px solid #e2e8f0; border-radius: .75rem; margin: .75rem 0; padding: 1rem; }
        a { color: #b45309; font-weight: 700; }
        p { color: #475569; }
    </style>
</head>
<body>
    <main>
        <p>Shared collection</p>
        <h1>{{ $collection->name }}</h1>
        @forelse ($collection->businesses as $business)
            <article>
                <a href="{{ route('businesses.show', $business) }}">{{ $business->name }}</a>
                <p>{{ $business->category }} &middot; {{ $business->location }}</p>
            </article>
        @empty
            <p>No public businesses in this collection.</p>
        @endforelse
        <p><a href="{{ route('home') }}">Visit Noir Directory</a></p>
    </main>
</body>
</html>
