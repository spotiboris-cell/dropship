<x-filament::section heading="Povezani servisi" icon="lucide-plug" description="Ključevi stoje samo na serveru. Ovdje se vidi samo jesu li upisani.">
    @foreach ($services as $name => [$isReady, $text])
        <div class="adm-row" style="flex-wrap:wrap;justify-content:space-between;padding:.7rem 0;{{ $loop->first ? '' : 'border-top:1px solid var(--adm-line)' }}"><strong>{{ $name }}</strong><x-admin::status :tone="$isReady ? 'success' : 'neutral'" style="overflow-wrap:anywhere;min-width:0">{{ $text }}</x-admin::status></div>
    @endforeach
</x-filament::section>
