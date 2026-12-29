@props(['category'])
<a href="{{ $category->url() }}" class="group flex min-h-40 flex-col overflow-hidden rounded-4xl bg-tile transition hover:bg-sky md:min-h-52">
    @if ($image = $category->imageUrl())<span class="block aspect-4/3 overflow-hidden"><img src="{{ $image }}" alt="" width="1200" height="900" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105"></span>@endif
    <span class="flex grow flex-col justify-between gap-2 p-4 md:p-6"><span class="text-lg font-bold leading-tight tracking-tight [overflow-wrap:anywhere] md:text-2xl">{{ $category->name }}</span><span class="text-muted">Proizvoda: {{ $category->total }}</span></span>
</a>
