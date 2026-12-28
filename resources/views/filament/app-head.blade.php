<link rel="manifest" href="/admin.webmanifest" crossorigin="use-credentials">
<link rel="apple-touch-icon" href="/aplikacija/ikona-apple-180.png">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ \App\Support\Shop::name() }}">
<script>
    // Chrome ponudu za instalaciju javlja odmah po otvaranju, a dugme je na stranici „Aplikacija na telefonu“.
    addEventListener('beforeinstallprompt', (event) => { window.installPrompt = event; });
</script>
