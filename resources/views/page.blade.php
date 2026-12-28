<x-layout :title="$page->title">
    <div class="wrap pb-20 pt-30 md:pb-28 md:pt-36"><h1 class="display mb-10">{{ $page->title }}</h1><div class="prose-shop text-lg">{!! \App\Support\PageText::html($page) !!}</div>@if (in_array($page->slug, ['uslovi-kupovine', 'obrazac-za-odustanak']))<button type="button" @click="window.print()" class="btn no-print mt-6 bg-ink">Odštampaj</button>@endif</div>
</x-layout>
