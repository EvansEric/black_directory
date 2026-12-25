<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">

<head>
    @unless ($isDraftPreview ?? false)
    <script async src="https://www.googletagmanager.com/gtm.js?id=GTM-NGTSDXPP"></script>
    <script>
        window.dataLayer = window.dataLayer || [];

        function gtag() {
            dataLayer.push(arguments);
        }
        gtag('js', new Date());
    </script>
    @endunless
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-seo :title="$title ?? null" :business="$business ?? null" />

    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">

    <link rel="icon" href="{{ asset('images/favicon.ico') }}" sizes="32x32">
    <meta name="theme-color" content="#0f172a">
    <meta name="format-detection" content="telephone=no">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">

    @unless ($isDraftPreview ?? false)
        <x-recaptcha-script />
    @endunless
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