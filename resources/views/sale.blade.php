<x-layout title="Akcije">
    <section class="rounded-b-[clamp(28px,4vw,56px)] bg-deal"><div class="wrap pb-12 pt-30 md:pt-36"><h1 class="display">Akcije</h1></div></section>
    <div class="wrap flex flex-col gap-8 pb-20 pt-10 md:pb-28">
        @if ($products->isEmpty())<p class="text-xl">Trenutno nema proizvoda na akciji. <a class="underline" href="{{ route('categories') }}">Pogledaj sve kategorije</a></p>
        @else<div class="products">@foreach ($products as $product)<x-card :$product />@endforeach</div>{{ $products->links('components.pages') }}@endif
    </div>
</x-layout>
