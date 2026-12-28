@php
    use App\Support\Text;
    $schema = [
        '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $product->name, 'sku' => $product->sku,
        'description' => $product->description, 'image' => $product->images->map(fn ($i) => url($i->url()))->all(),
        'offers' => ['@type' => 'Offer', 'url' => $product->url(), 'priceCurrency' => config('shop.currency'), 'price' => $product->currentPrice(), 'availability' => 'https://schema.org/'.($product->isAvailable() ? 'InStock' : 'OutOfStock')],
    ];
@endphp
<x-layout :title="$product->seo_title ?: $product->name" :description="$product->seo_description ?: $product->name.'. '.Text::km($product->currentPrice()).'. '.$product->description" :image="$product->imageUrl()">
    <x-slot:head><script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script></x-slot>
    <div class="wrap pt-26">
        <nav aria-label="Putanja" class="pb-4.5"><a href="{{ route('home') }}" class="underline">Početna</a> @if ($category)@if ($category->parent)/ <a href="{{ $category->parent->url() }}" class="underline">{{ $category->parent->name }}</a> @endif/ <a href="{{ $category->url() }}" class="underline">{{ $category->name }}</a>@endif</nav>
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] lg:gap-16">
            <div x-data="{ shown: 0 }" class="flex flex-col gap-3">
                @forelse ($product->images as $image)
                    <div x-show="shown === {{ $loop->index }}" @if (! $loop->first) x-cloak @endif class="overflow-hidden rounded-[44px] bg-tile"><img src="{{ $image->url() }}" alt="{{ $product->name }}" width="800" height="800" class="aspect-square w-full object-contain p-[7%] mix-blend-multiply" @if ($loop->first) fetchpriority="high" @endif></div>
                @empty
                    <div class="grid aspect-square place-items-center rounded-[44px] bg-tile text-muted">Fotografija uskoro</div>
                @endforelse
                @if ($product->images->count() > 1)<div class="flex flex-wrap gap-2.5">@foreach ($product->images as $image)<button type="button" @click="shown = {{ $loop->index }}" aria-label="Fotografija {{ $loop->iteration }}" class="size-20 cursor-pointer rounded-2xl bg-tile p-1.5"><img src="{{ $image->url() }}" alt="" class="size-full object-contain mix-blend-multiply"></button>@endforeach</div>@endif
            </div>
            <div class="flex flex-col gap-6 pt-2">
                <h1 class="text-[clamp(32px,3.7vw,54px)] font-bold leading-none tracking-[-0.04em] [overflow-wrap:anywhere] text-balance">{{ $product->name }}</h1>
                <div class="flex flex-wrap items-baseline gap-x-5 gap-y-1.5"><span class="text-[40px] font-bold leading-none tracking-tight">{{ Text::km($product->currentPrice()) }}</span>@if ($product->isDiscounted())<s class="text-xl text-muted">{{ Text::km($product->price) }}</s>@endif<span @class(['font-medium', 'text-action' => $product->isAvailable(), 'text-danger' => ! $product->isAvailable()])>{{ $product->isAvailable() ? 'Na zalihi, '.$product->stock.' kom.' : 'Trenutno nema na zalihi' }}</span>@if ($product->isDiscounted())<x-lowest-price :$product class="w-full text-base" />@endif</div>
                @if ($variants->isNotEmpty())
                    <div role="group" aria-label="Izaberi varijantu" class="flex flex-wrap gap-2.5">
                        @foreach ($variants as $variant)
                            <a href="{{ $variant->url() }}" @if ($variant->is($product)) aria-current="true" @endif @class(['rounded-full px-5 py-3 font-medium', 'bg-ink text-white' => $variant->is($product), 'bg-tile' => ! $variant->is($product), 'opacity-50 line-through' => ! $variant->isAvailable()])>{{ $variant->variant_label }}</a>
                        @endforeach
                    </div>
                @endif
                @if ($product->codes->isNotEmpty())
                    <div x-data="codeCheck(@js($product->codes->pluck('normalized')))" class="flex flex-col gap-3 rounded-[28px] bg-tile p-5.5">
                        <label for="code" class="text-xl font-semibold">Odgovara li tvom modelu?</label>
                        <input id="code" x-model="value" autocomplete="off" placeholder="Oznaka, npr. {{ $product->codes->last()->code }}" class="min-h-14 w-full rounded-full bg-white px-5.5 text-lg">
                        <p role="status" class="font-medium"><span x-show="state === 'idle'">Razmaci i crtice nisu važni.</span><span x-cloak x-show="state === 'yes'" class="text-action">Da, ta oznaka je navedena uz ovaj proizvod.</span><span x-cloak x-show="state === 'no'">Ta oznaka nije navedena. Nazovi {{ \App\Support\Shop::phone() }} prije narudžbe.</span></p>
                    </div>
                @endif
                @if ($product->isAvailable())
                    <div x-data="{ quantity: 1 }" class="flex flex-wrap gap-2.5">
                        <div class="flex items-center rounded-full bg-tile"><button type="button" @click="quantity = Math.max(1, quantity - 1)" aria-label="Smanji količinu" class="h-15 w-13 cursor-pointer text-2xl">−</button><span x-text="quantity" aria-live="polite" class="min-w-6 text-center text-lg font-bold">1</span><button type="button" @click="quantity = Math.min({{ $product->stock }}, quantity + 1)" aria-label="Povećaj količinu" class="h-15 w-13 cursor-pointer text-2xl">+</button></div>
                        <button type="button" @click="$store.cart.add({{ $product->id }}, quantity)" class="btn min-h-15 grow basis-55 bg-action text-lg">Dodaj u košaricu</button>
                    </div>
                @else
                    <a href="{{ \App\Support\Shop::phoneLink() }}" class="btn min-h-15 bg-ink text-lg"><x-sign name="phone" size="20" />Pitaj kada stiže</a>
                @endif
                <p class="text-muted">Stiže za {{ $delivery ?? \App\Support\Shop::deliveryTime().' radnim danom' }}{{ $payment === '' ? '' : ', plaćaš '.($payment === 'pouzećem' ? 'kuriru' : $payment) }}. Dostava je {{ Text::shortKm(\App\Support\Shop::deliveryFee()) }}, a preko {{ Text::shortKm(\App\Support\Shop::freeDeliveryOver()) }} besplatna.</p>
            </div>
        </div>
        <section class="section">
            <h2 class="title">Karakteristike</h2>
            <dl class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
                @foreach ([...$product->specs->sortBy('attribute.position')->map(fn ($s) => [$s->attribute->name, $s->display()]), ...($product->brand ? [['Marka', $product->brand->name]] : []), ['Jamstvo', $product->warranty_months === 12 ? '1 godina' : $product->warranty_months.' mj.'], ['Šifra', $product->sku]] as [$name, $value])
                    <div class="flex flex-col justify-between gap-6.5 rounded-[28px] bg-tile p-5.5"><dt class="text-muted">{{ $name }}</dt><dd class="text-[clamp(22px,2.6vw,36px)] font-bold leading-none tracking-tight">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </section>
        <section class="grid gap-x-16 gap-y-10 pt-16 md:grid-cols-2 md:pt-24">
            @if ($product->description)<div><h2 class="title mb-4">Opis</h2><p class="max-w-prose whitespace-pre-line text-lg">{{ $product->description }}</p></div>@endif
            @if (array_filter($product->only(array_keys(\App\Support\ProductSafety::FIELDS))) !== [])
                <div>
                    <h2 class="title mb-4">Proizvođač i sigurnost</h2>
                    <dl class="flex max-w-prose flex-col gap-5 text-lg">
                        @foreach (\App\Support\ProductSafety::FIELDS as $field => $label)
                            @if (filled($product->$field))<div><dt class="text-muted">{{ $label }}</dt><dd class="whitespace-pre-line [overflow-wrap:anywhere]">{{ $product->$field }}</dd></div>@endif
                        @endforeach
                    </dl>
                </div>
            @endif
            @if ($product->codes->isNotEmpty())<div><h2 class="title mb-4">Oznake i modeli</h2><p class="text-lg font-semibold [overflow-wrap:anywhere]">{{ $product->codes->pluck('code')->join(', ') }}</p></div>@endif
        </section>
    </div>
    <div class="pb-20 md:pb-28">@if ($similar->isNotEmpty())<section class="wrap section"><x-heading>Slični proizvodi</x-heading><div class="products">@foreach ($similar as $item)<x-card :product="$item" />@endforeach</div></section>@endif</div>
</x-layout>
