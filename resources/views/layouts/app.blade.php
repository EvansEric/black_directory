<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">

<head>
    <script async src="https://www.googletagmanager.com/gtm.js?id=GTM-NGTSDXPP"></script>
    <script>
        window.dataLayer = window.dataLayer || [];

        function gtag() {
            dataLayer.push(arguments);
        }
        gtag('js', new Date());
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <x-seo :title="$title ?? null" />

    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">

    <link rel="icon" href="{{ asset('images/favicon.ico') }}" sizes="32x32">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body
    x-data
    :class="$store.theme.dark ? 'dark' : ''"
    class="font-sans text-slate-800 flex flex-col min-h-screen bg-slate-50">

    {{ $slot ?? '' }}
    @yield('content')

    @livewireScripts
</body>

</html>