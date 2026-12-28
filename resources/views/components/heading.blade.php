@props(['href' => null, 'link' => null])
<div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-3">
    <h2 class="title">{{ $slot }}</h2>
    @if ($href)<a href="{{ $href }}" class="group flex min-h-11 items-center gap-2 text-lg font-semibold">{{ $link }}<x-sign name="arrow" size="20" class="transition group-hover:translate-x-1" /></a>@endif
</div>
