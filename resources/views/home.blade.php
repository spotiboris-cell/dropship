@php use App\Support\Text; @endphp
<x-layout>
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'Store', 'name' => \App\Support\Shop::name(), 'url' => url('/'), 'logo' => url('/aplikacija/ikona-512.png'), 'telephone' => \App\Support\Shop::phone(), 'address' => \App\Models\Setting::get('address')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    </x-slot>

    <section class="wrap flex flex-col gap-8 pt-30 md:gap-12 md:pt-36">
        <div class="relative isolate flex aspect-4/5 flex-col justify-end overflow-hidden rounded-4xl bg-band p-7 text-white sm:aspect-2/1 md:p-12 lg:aspect-9/4">
            <picture>
                <source media="(min-width: 640px)" srcset="{{ asset('naslovna/od-nas-do-tebe.webp') }}">
                <img src="{{ asset('naslovna/od-nas-do-tebe-mobitel.webp') }}" alt="Predaja paketa iz ruke u ruku na kućnim vratima" fetchpriority="high" class="absolute inset-0 -z-20 size-full object-cover">
            </picture>
            <div class="absolute inset-x-0 bottom-0 -z-10 h-3/4 bg-linear-to-t from-band via-band/70 to-transparent"></div>
            <h1 class="display"><span class="sr-only">{{ \App\Support\Shop::name() }}. </span>Od nas <br>do tebe.</h1>
        </div>
        <x-search-box />
    </section>

    @if ($banner)
        <section class="wrap pt-16">
            <a href="{{ $banner->link ?: route('sale') }}" class="flex flex-wrap items-center justify-between gap-6 overflow-hidden rounded-4xl bg-band p-8 text-white">
                <span class="flex flex-col gap-2"><span class="title">{{ $banner->title }}</span><span>{{ $banner->text }}</span></span>
                @if ($banner->image)<img src="{{ Storage::disk('public')->url($banner->image) }}" alt="" class="max-h-60 rounded-3xl" loading="lazy">@endif
            </a>
        </section>
    @endif

    @if ($categories->isNotEmpty())
    <section class="wrap section">
        <x-heading :href="route('categories')" link="Sve kategorije">Kategorije</x-heading>
        <div class="grid grid-cols-2 gap-2.5 md:grid-cols-3 md:gap-4.5">
            @foreach ($categories as $category)
                <x-category-card :$category />
            @endforeach
        </div>
    </section>
    @endif

    @if ($best->isNotEmpty())
        <section class="wrap section"><x-heading>Najprodavanije</x-heading><div class="products">@foreach ($best as $product)<x-card :$product />@endforeach</div></section>
    @endif

    @if ($sale->isNotEmpty())
        @php($main = $sale->first())
        <section class="wrap section">
            <x-heading :href="route('sale')" link="Sve akcije">Akcije</x-heading>
            <div class="grid gap-4.5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <article class="group relative flex min-h-150 md:min-h-135 flex-col justify-between overflow-hidden rounded-4xl bg-deal p-6 md:p-11">
                    @if ($main->imageUrl())<img src="{{ $main->imageUrl() }}" alt="" loading="lazy" class="absolute bottom-6 right-6 h-[52%] w-[calc(100%-3rem)] rounded-3xl bg-white object-contain p-4 max-md:bottom-56 max-md:h-52 md:bottom-11 md:right-11 md:h-[64%] md:w-[52%]">@endif
                    <h3 class="relative max-w-[14em] text-[clamp(28px,3.2vw,46px)] font-bold leading-none tracking-[-0.04em]"><a href="{{ $main->url() }}">{{ $main->name }}</a></h3>
                    <div class="relative flex flex-col items-start gap-3.5"><div><s class="text-lg">{{ Text::km($main->price) }}</s><span class="block text-[clamp(38px,4.2vw,56px)] font-bold leading-none tracking-[-0.04em]">{{ Text::km($main->sale_price) }}</span><x-lowest-price :product="$main" class="mt-2 block max-w-[15em] text-sm !text-ink" /></div><button type="button" @click="$store.cart.add({{ $main->id }})" class="btn bg-ink">Dodaj u košaricu</button></div>
                </article>
                <div class="flex flex-col gap-4.5">
                    @foreach ($sale->skip(1) as $product)
                        <a href="{{ $product->url() }}" class="group relative flex min-h-62 flex-1 flex-col justify-between overflow-hidden rounded-4xl bg-tile p-6">
                            @if ($product->imageUrl())<img src="{{ $product->imageUrl() }}" alt="" loading="lazy" class="absolute bottom-[8%] right-0 h-[62%] w-[56%] object-contain mix-blend-multiply transition duration-500 group-hover:scale-105">@endif
                            <h3 class="relative text-xl font-semibold leading-tight">{{ $product->name }}</h3>
                            <span class="relative flex flex-col items-start"><s class="text-muted">{{ Text::km($product->price) }}</s><span class="rounded-lg bg-deal px-2.5 py-0.5 text-2xl font-bold tracking-tight">{{ Text::km($product->sale_price) }}</span><x-lowest-price :$product class="mt-1.5 max-w-[9em] text-sm leading-tight" /></span>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="mt-16 rounded-[clamp(28px,4vw,56px)] bg-ink text-white md:mt-28">
        <div class="wrap flex flex-col gap-8 py-12 md:gap-15 md:py-22">
            <h2 class="title max-w-[14em]">Od narudžbe do tvojih vrata</h2>
            <ol class="grid gap-4.5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([['Rok uz proizvod', 'Na stranici svakog proizvoda piše koliko traje dostava.'], ['Izravno tebi', 'Većina proizvoda putuje od dobavljača iz Kine na tvoju adresu, pa dostava traje dulje nego iz domaće trgovine.'], \App\Services\Payments::isCashOnly() ? ['Pouzećem', 'Plaćaš kuriru. Kartica i registracija nisu potrebne.'] : ['Bez registracije', 'Plaćaš '.\App\Services\Payments::text().'.'], [\App\Models\Setting::get('return_days', '14').' dana', 'Možeš odustati od kupnje bez objašnjenja.']] as [$big, $small])
                    <li class="flex flex-col gap-2.5 border-t-3 border-white pt-5"><span class="text-[clamp(26px,2.5vw,34px)] font-bold leading-[1.05] tracking-tight">{{ $big }}</span><span class="text-soft">{{ $small }}</span></li>
                @endforeach
            </ol>
            <p class="text-xl font-medium">Dostava je {{ Text::shortKm(\App\Support\Shop::deliveryFee()) }}, a preko {{ Text::shortKm(\App\Support\Shop::freeDeliveryOver()) }} besplatna.</p>
        </div>
    </section>

    <div class="pb-16 md:pb-28">
        @if ($recommended->isNotEmpty())
            <section class="wrap section"><x-heading>Preporučujemo</x-heading>
                <div class="grid snap-x snap-mandatory auto-cols-[64%] grid-flow-col gap-2.5 overflow-x-auto [scrollbar-width:none] md:auto-cols-[minmax(250px,23%)] md:gap-4.5">@foreach ($recommended as $product)<x-card :$product />@endforeach</div>
            </section>
        @endif
    </div>
</x-layout>
