@props(['name', 'size' => 22])
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" {{ $attributes->class('shrink-0') }}>
@switch($name)
    @case('search')<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>@break
    @case('cart')<path d="M5 8h14l-1 12H6z"/><path d="M9 10V7a3 3 0 0 1 6 0v3"/>@break
    @case('phone')<path d="M6 3h3l2 5-2.5 1.5a12 12 0 0 0 6 6L16 13l5 2v3a3 3 0 0 1-3 3A15 15 0 0 1 3 6a3 3 0 0 1 3-3z"/>@break
    @case('plus')<path d="M12 5v14M5 12h14"/>@break
    @case('close')<path d="m6 6 12 12M18 6 6 18"/>@break
    @case('arrow')<path d="M5 12h14M13 6l6 6-6 6"/>@break
    @case('down')<path d="m6 9 6 6 6-6"/>@break
    @case('pause')<path d="M9 6v12M15 6v12"/>@break
    @case('play')<path d="M8 5.5v13l10-6.5z"/>@break
@endswitch
</svg>
