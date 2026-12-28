{{-- Prazna lista: šta nedostaje i dugme za sljedeći korak. --}}
@props(['heading', 'icon' => 'lucide-inbox', 'text' => null])
<div {{ $attributes->class('adm-empty') }}>
    {{ svg($icon) }}
    <strong>{{ $heading }}</strong>
    @if ($text)<p class="adm-muted">{{ $text }}</p>@endif
    @if ($slot->isNotEmpty())<div class="adm-row" style="margin-top:.75rem">{{ $slot }}</div>@endif
</div>
