@props(['title' => null, 'description' => null, 'image' => null, 'noindex' => false])
<!doctype html>
<html lang="hr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' | '.\App\Support\Shop::name() : \App\Support\Shop::name() }}</title>
    <meta name="description" content="{{ $description ?? \App\Support\Shop::name().'. Dostava u cijeloj '.\App\Support\Shop::countryName().', plaćanje '.\App\Services\Payments::text().'.' }}">
    @if ($noindex)<meta name="robots" content="noindex">@endif
    <link rel="canonical" href="{{ url()->current() }}{{ (int) request('page') > 1 ? '?page='.(int) request('page') : '' }}">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <meta property="og:site_name" content="{{ \App\Support\Shop::name() }}">
    <meta property="og:title" content="{{ $title ?? \App\Support\Shop::name() }}">
    <meta property="og:image" content="{{ url($image ?? '/aplikacija/dijeljenje.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{ $head ?? '' }}
</head>
<body x-data class="bg-white text-ink">
    <a href="#sadrzaj" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-full focus:bg-ink focus:px-5 focus:py-3 focus:text-white">Preskoči na sadržaj</a>
    <x-site-header />
    <main id="sadrzaj">{{ $slot }}</main>
    <x-site-footer />
    <x-loading />
    @guest
        <script>
            addEventListener('load', () => {
                const data = new FormData();
                data.append('_token', document.querySelector('meta[name="csrf-token"]').content);
                data.append('adresa', location.pathname + location.search);
                data.append('izvor', document.referrer);
                navigator.sendBeacon?.('{{ route('visit', absolute: false) }}', data);
            });
        </script>
    @endguest
</body>
</html>
