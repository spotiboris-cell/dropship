<x-layout title="Sve kategorije">
    <div class="wrap pb-20 pt-30 md:pt-36">
        <h1 class="display mb-10">Sve kategorije</h1>
        <div class="grid gap-4.5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($categories as $category)
                <section class="overflow-hidden rounded-4xl bg-tile">
                    @if ($image = $category->imageUrl())<a href="{{ $category->url() }}" tabindex="-1" aria-hidden="true" class="block aspect-4/3"><img src="{{ $image }}" alt="" width="1200" height="900" loading="lazy" class="size-full object-cover"></a>@endif
                    <div class="p-6 md:p-8">
                    <h2 class="mb-3 text-2xl font-bold tracking-tight"><a href="{{ $category->url() }}" class="hover:underline">{{ $category->name }}</a></h2>
                    @foreach ($category->children as $child)<a href="{{ $child->url() }}" class="flex min-h-11 items-center hover:underline">{{ $child->name }}</a>@endforeach
                    </div>
                </section>
            @endforeach
        </div>
    </div>
</x-layout>
