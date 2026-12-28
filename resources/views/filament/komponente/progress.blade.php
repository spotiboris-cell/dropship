{{-- Napredak dugog posla: koliko je urađeno od ukupno. --}}
@props(['label', 'value' => 0, 'max' => 0])
<div {{ $attributes->class('adm-progress') }}>
    <div class="adm-progress-head"><strong>{{ $label }}</strong><span class="adm-muted">{{ number_format($value, 0, ',', '.') }} od {{ number_format($max, 0, ',', '.') }}</span></div>
    <progress value="{{ $value }}" max="{{ max(1, $max) }}" aria-label="{{ $label }}"></progress>
</div>
