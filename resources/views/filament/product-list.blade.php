{{-- Stilovi su u oznakama jer administracija ne koristi CSS trgovine. --}}
<x-filament-widgets::widget>
    <x-filament::section :heading="$heading">
        @forelse ($rows as $row)
            <div style="display:flex;gap:1rem;justify-content:space-between;padding:.6rem 0;{{ $loop->first ? '' : 'border-top:1px solid rgba(138,152,165,.25)' }}">
                <span style="min-width:0;overflow-wrap:anywhere">@if ($row['url'])<x-filament::link :href="$row['url']" color="gray">{{ $row['name'] }}</x-filament::link>@else{{ $row['name'] }}@endif</span>
                <span style="flex:none;text-align:right"><strong>{{ $row['value'] }}</strong><br><small style="opacity:.7">{{ $row['note'] }}</small></span>
            </div>
        @empty
            <p style="opacity:.7">{{ $empty }}</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
