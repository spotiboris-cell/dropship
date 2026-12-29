@php($brand = $brands->firstWhere('slug', $filters['marka']))
<x-layout :title="trim(($category->seo_title ?: $category->name.($category->is($parent) ? '' : ' - '.$parent->name)).' '.$brand?->name)" :description="$category->seo_description" :noindex="$filters['od'] !== null || $filters['do'] !== null || $filters['red'] || $filters['dostupno']">
    <section class="rounded-b-[clamp(28px,4vw,56px)] bg-sky">
        @php($image = $category->imageUrl() ?? $parent->imageUrl())
        <div @class(['wrap pb-8 pt-28 md:pb-12 md:pt-34', 'grid items-center gap-6.5 md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] md:gap-14' => $image])>
        <div class="flex min-w-0 flex-col gap-6.5">
            <nav aria-label="Putanja"><a href="{{ route('home') }}" class="underline">Početna</a> / @unless ($category->is($parent))<a href="{{ $parent->url() }}" class="underline">{{ $parent->name }}</a> / @endunless{{ $category->name }}</nav>
            <h1 class="display">{{ $category->is($parent) ? $parent->name : $parent->name.': '.Str::lcfirst($category->name) }}{{ $brand ? ' '.$brand->name : '' }}</h1>
            @if ($category->intro)<p class="max-w-prose">{{ $category->intro }}</p>@endif
            @if ($parent->children->count() > 1)
                <div class="flex flex-wrap gap-2">
                    <a href="{{ $parent->url() }}" @class(['pill', 'bg-ink text-white' => $category->is($parent), 'bg-white' => ! $category->is($parent)])>Sve</a>
                    @foreach ($parent->children as $child)<a href="{{ $child->url() }}" @class(['pill', 'bg-ink text-white' => $child->is($category), 'bg-white' => ! $child->is($category)])>{{ $child->name }}</a>@endforeach
                </div>
            @endif
        </div>
        @if ($image)<img src="{{ $image }}" alt="" width="1200" height="900" fetchpriority="high" class="aspect-4/3 w-full rounded-4xl object-cover">@endif
        </div>
    </section>
    <section class="wrap flex flex-col gap-8 pb-20 pt-7 md:pb-28">
        <form action="{{ $category->url() }}" class="grid grid-cols-2 items-center gap-2 md:flex md:flex-wrap" x-data @change="$el.requestSubmit()">
            @if ($brands->isNotEmpty())
                <select name="marka" aria-label="Marka" class="pill col-span-2 min-w-0 max-w-full bg-tile"><option value="">Sve marke</option>@foreach ($brands as $b)<option value="{{ $b->slug }}" @selected($b->slug === $filters['marka'])>{{ $b->name }} ({{ $b->products_count }})</option>@endforeach</select>
            @endif
            <input name="od" value="{{ $filters['od'] }}" inputmode="decimal" aria-label="Cijena od, {{ \App\Support\Text::currency() }}" placeholder="Cijena od" class="pill w-full min-w-0 md:w-33 bg-tile">
            <input name="do" value="{{ $filters['do'] }}" inputmode="decimal" aria-label="Cijena do, {{ \App\Support\Text::currency() }}" placeholder="Cijena do" class="pill w-full min-w-0 md:w-33 bg-tile">
            <label class="pill gap-2.5 bg-tile"><input type="checkbox" name="dostupno" value="1" @checked($filters['dostupno']) class="size-5 accent-action">Na zalihi</label>
            <select name="red" aria-label="Poredaj" class="pill min-w-0 max-w-full bg-tile md:ml-auto">@foreach (['' => 'Najprodavanije', 'cijena' => 'Cijena, niža prvo', '-cijena' => 'Cijena, viša prvo', 'naziv' => 'Naziv, A do Ž', 'novo' => 'Najnovije'] as $value => $label)<option value="{{ $value }}" @selected($value === (string) $filters['red'])>{{ $label }}</option>@endforeach</select>
            <noscript><button class="btn bg-ink">Primijeni</button></noscript>
        </form>
        <p class="text-muted">Pronađeno: {{ $products->total() }}</p>
        @if ($products->isEmpty())
            <p class="text-2xl font-semibold">Nema proizvoda s tim filterima. <a href="{{ $category->url() }}" class="underline">Ukloni filtere</a></p>
        @else
            <div class="products">@foreach ($products as $product)<x-card :$product />@endforeach</div>
            {{ $products->links('components.pages') }}
        @endif
    </section>
</x-layout>
