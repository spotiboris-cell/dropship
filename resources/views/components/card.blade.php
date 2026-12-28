@props(['product'])
<article class="group flex min-w-0 snap-start flex-col gap-3.5">
    <div class="relative overflow-hidden rounded-[28px] bg-tile">
        <a href="{{ $product->url() }}" tabindex="-1" aria-hidden="true" class="block">
            @if ($product->imageUrl())
                <img src="{{ $product->imageUrl() }}" alt="" width="600" height="648" loading="lazy" class="aspect-[1/1.08] w-full object-contain p-[9%] mix-blend-multiply transition duration-500 group-hover:scale-105">
            @else
                <span class="grid aspect-[1/1.08] place-items-center p-6 text-center text-muted">Fotografija uskoro</span>
            @endif
        </a>
        @if ($product->isAvailable())
            <button type="button" @click="$store.cart.add({{ $product->id }})" aria-label="Dodaj u košaricu: {{ $product->name }}" class="absolute bottom-3 right-3 grid size-13 cursor-pointer place-items-center rounded-full bg-action text-white transition hover:scale-110"><x-sign name="plus" size="24" /></button>
        @else
            <span class="absolute bottom-3 left-3 rounded-full bg-white px-3 py-1 text-sm font-medium">Trenutno nema</span>
        @endif
    </div>
    <a href="{{ $product->url() }}" class="flex flex-col gap-1 px-1">
        <span class="line-clamp-3 font-medium leading-tight [overflow-wrap:anywhere] md:text-lg md:leading-tight">{{ $product->name }}</span>
        <span class="flex flex-wrap items-baseline gap-x-2.5 text-xl font-bold tracking-tight md:text-[23px]">{{ \App\Support\Text::km($product->currentPrice()) }}
            @if ($product->isDiscounted())<s class="text-base font-normal tracking-normal text-muted">{{ \App\Support\Text::km($product->price) }}</s>
                <x-lowest-price :$product class="w-full text-sm leading-tight" />@endif
        </span>
    </a>
</article>
