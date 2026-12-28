{{-- Staro i novo jedno pored drugog, npr. naslov dobavljača i AI prijedlog. max je preporučena dužina, busy prikazuje obris dok se tekst pravi. --}}
@props(['label', 'original' => null, 'optimized' => null, 'max' => null, 'busy' => false, 'originalLabel' => 'original', 'optimizedLabel' => 'AI prijedlog'])
@php($length = mb_strlen((string) $optimized))
<div {{ $attributes->class('adm-card adm-compare') }}>
    <section>
        <header><span>{{ $label }}: {{ $originalLabel }}</span><span>{{ mb_strlen((string) $original) }} zn.</span></header>
        <div class="adm-compare-text">@if (filled($original)){{ $original }}@else<span class="adm-muted">Nema teksta</span>@endif</div>
    </section>
    <section data-new aria-live="polite" aria-busy="{{ $busy ? 'true' : 'false' }}">
        <header>
            <span>{{ svg('lucide-sparkles') }} {{ $label }}: {{ $optimizedLabel }}</span>
            @if (filled($optimized) && ! $busy)
                @if ($max && $length > $max)<x-admin::status tone="warning">{{ $length }} od {{ $max }} zn.</x-admin::status>@else<span>{{ $length }}{{ $max ? " od $max" : '' }} zn.</span>@endif
            @endif
        </header>
        @if ($busy)
            <x-admin::skeleton :lines="3" />
        @elseif (filled($optimized))
            <div class="adm-compare-text">{{ $optimized }}</div>
        @else
            <p class="adm-muted">Prijedlog još nije napravljen.</p>
        @endif
    </section>
</div>
