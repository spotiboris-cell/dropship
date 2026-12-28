<link rel="stylesheet" href="{{ asset('css/administracija.css') }}?v={{ filemtime(public_path('css/administracija.css')) }}">
{{-- Naziv trgovine u gornjoj traci na telefonu ispisuje CSS. --}}
<style>:root { --adm-shop: "{{ preg_replace('/[^\pL\pN .,&\-]/u', '', \App\Support\Shop::name()) }}"; }</style>
<link rel="manifest" href="/admin.webmanifest" crossorigin="use-credentials">
<link rel="apple-touch-icon" href="/aplikacija/ikona-apple-180.png">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ \App\Support\Shop::name() }}">
<script>
    // Chrome ponudu za instalaciju javlja odmah po otvaranju, a dugme je na stranici „Aplikacija na telefonu“.
    addEventListener('beforeinstallprompt', (event) => { window.installPrompt = event; });
</script>
