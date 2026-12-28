@if (! $isConfigured)
    <x-filament::section icon="lucide-key-round" icon-color="warning" heading="AI još nije povezan"><p>Na <strong>platform.claude.com</strong> napravi API ključ i upiši ga na serveru u datoteku <code>.env</code> kao <code>ANTHROPIC_API_KEY=…</code>. Ključ se ne upisuje ovdje i nikad se ne prikazuje u administraciji.</p></x-filament::section>
@endif
<x-admin::bar>
    <x-admin::bar-item label="Čeka tvoj pregled">{{ $ready }}</x-admin::bar-item>
    <x-admin::bar-item label="U obradi"><x-admin::status :tone="$busy ? 'info' : 'neutral'" :busy="$busy > 0">{{ $busy }}</x-admin::status></x-admin::bar-item>
    <x-admin::bar-item label="Bez hrvatskog naziva">{{ number_format($missing, 0, ',', '.') }}</x-admin::bar-item>
    <x-admin::bar-item label="Ovaj mjesec">{{ $month }} obrada, {{ number_format($tokens, 0, ',', '.') }} tokena</x-admin::bar-item>
</x-admin::bar>
