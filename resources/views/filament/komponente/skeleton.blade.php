{{-- Obris teksta koji se učitava. --}}
@props(['lines' => 3])
<div {{ $attributes->merge(['role' => 'status']) }}>
    <span class="fi-sr-only">Učitavam…</span>
    @for ($i = 1; $i <= $lines; $i++)<span class="adm-skeleton" style="width:{{ $i === (int) $lines ? 55 : 100 - $i * 4 }}%"></span>@endfor
</div>
