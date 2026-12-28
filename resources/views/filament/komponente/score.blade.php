{{-- Rezultat od 0 do 100, npr. SEO. Ispod 50 je crven, ispod 80 narančast. --}}
@props(['value', 'label' => 'SEO rezultat'])
@php($value = max(0, min(100, (int) $value)))
@php([$tone, $text] = match (true) { $value >= 80 => ['success', 'Dobro'], $value >= 50 => ['warning', 'Može bolje'], default => ['danger', 'Slabo'] })
<div {{ $attributes->class('adm-score')->merge(['data-tone' => $tone]) }}>
    <svg viewBox="0 0 40 40" role="img" aria-label="{{ $label }}: {{ $value }} od 100">
        <circle cx="20" cy="20" r="17" /><circle cx="20" cy="20" r="17" pathLength="100" stroke-dasharray="100" stroke-dashoffset="{{ 100 - $value }}" @if ($value === 0) style="stroke:none" @endif />
        <text x="20" y="20.5">{{ $value }}</text>
    </svg>
    <div class="adm-score-text"><div>{{ $label }}</div><div class="adm-muted">{{ $text }}</div></div>
</div>
