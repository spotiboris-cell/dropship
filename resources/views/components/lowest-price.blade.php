@props(['product'])
@if ($product->lowest_price)<span {{ $attributes->class('font-normal tracking-normal text-muted') }}>Najniža cijena u 30 dana prije sniženja: {{ \App\Support\Text::km($product->lowest_price) }}</span>@endif
