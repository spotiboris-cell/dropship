<header class="sticky top-0 z-30 -mb-19 px-2 pt-3 md:px-7">
    <div class="relative mx-auto flex min-h-16 max-w-340 items-center gap-4 rounded-full bg-white pl-5 pr-2.5 max-[379px]:gap-2 max-[379px]:pl-3.5 max-[379px]:pr-1.5 shadow-bar md:gap-8">
        <a href="{{ route('home') }}" class="flex min-h-11 shrink-0 items-center text-action"><x-logo class="h-8 w-auto max-[379px]:h-6 md:h-9" /></a>

        <details class="group" x-data @click.outside="$el.open = false" @keydown.escape="$el.open = false">
            <summary class="flex min-h-11 cursor-pointer list-none items-center gap-1.5 font-medium"><span class="hidden md:inline">Kategorije</span><span class="md:hidden">Izbornik</span><x-sign name="down" size="18" class="transition group-open:rotate-180" /></summary>
            <nav aria-label="Kategorije" class="absolute left-0 top-18.5 grid w-full max-w-170 rounded-4xl bg-white p-3.5 shadow-pop sm:grid-cols-2">
                @foreach ($menu as $category)
                    <a href="{{ $category->url() }}" class="rounded-2xl px-3.5 py-2.5 font-medium hover:bg-tile">{{ $category->name }}</a>
                @endforeach
                <a href="{{ route('sale') }}" class="rounded-2xl px-3.5 py-2.5 font-medium hover:bg-tile md:hidden">Akcije</a>
                <a href="{{ route('page', 'dostava') }}" class="rounded-2xl px-3.5 py-2.5 font-medium hover:bg-tile md:hidden">Dostava</a>
            </nav>
        </details>
        <a href="{{ route('sale') }}" class="hidden min-h-11 items-center font-medium lg:flex">Akcije</a>
        <a href="{{ route('page', 'dostava') }}" class="hidden min-h-11 items-center font-medium lg:flex">Dostava</a>

        <div class="ml-auto flex items-center gap-1.5">
            @if (\App\Support\Shop::phone())<a href="{{ \App\Support\Shop::phoneLink() }}" class="hidden min-h-11 items-center gap-2 px-3 font-medium lg:flex"><x-sign name="phone" size="20" />{{ \App\Support\Shop::phone() }}</a>@endif
            <a href="{{ route('search') }}" aria-label="Traži" class="grid size-11 place-items-center rounded-full bg-tile"><x-sign name="search" size="20" /></a>
            <button type="button" @click="$store.cart.toggle()" :aria-expanded="$store.cart.open" aria-label="Košarica" class="flex h-11 min-w-16 cursor-pointer items-center justify-center gap-2 rounded-full bg-ink px-3.5 max-[379px]:min-w-14 max-[379px]:gap-1.5 max-[379px]:px-2.5 font-semibold text-white"><x-sign name="cart" size="20" /><span x-text="$store.cart.data.count">0</span></button>
        </div>

        <section x-cloak x-show="$store.cart.open" x-transition.origin.top.right @keydown.escape.window="$store.cart.open = false" aria-label="Košarica" class="absolute right-0 top-18.5 flex max-h-[calc(100dvh-6rem)] w-full max-w-110 flex-col gap-4 overflow-y-auto rounded-4xl bg-white p-5.5 shadow-pop">
            <div class="flex items-center justify-between">
                <h2 class="text-2xl font-bold tracking-tight">Košarica</h2>
                <button type="button" @click="$store.cart.open = false" aria-label="Zatvori košaricu" class="grid size-11 cursor-pointer place-items-center rounded-full bg-tile"><x-sign name="close" size="20" /></button>
            </div>
            <p x-show="$store.cart.error" x-text="$store.cart.error" role="alert" class="font-medium text-danger"></p>
            <p x-show="!$store.cart.data.count" class="text-muted">Košarica je prazna. Dodaj proizvod znakom plus.</p>
            <template x-for="line in $store.cart.data.lines" :key="line.id">
                <div class="flex items-center gap-3">
                    <img :src="line.image || '/favicon.svg'" alt="" class="size-17 shrink-0 rounded-2xl bg-tile object-contain p-1">
                    <div class="min-w-0 flex-1">
                        <a :href="line.url" x-text="line.name" class="line-clamp-2 text-[15px] font-medium leading-tight"></a>
                        <span x-text="line.total" class="font-bold"></span>
                    </div>
                    <div class="flex items-center rounded-full bg-tile">
                        <button type="button" @click="$store.cart.update(line.id, line.quantity - 1)" aria-label="Smanji količinu" class="size-10 cursor-pointer text-lg">−</button>
                        <span x-text="line.quantity"></span>
                        <button type="button" @click="$store.cart.update(line.id, line.quantity + 1)" :disabled="line.quantity >= line.max" aria-label="Povećaj količinu" class="size-10 cursor-pointer text-lg disabled:opacity-30">+</button>
                    </div>
                </div>
            </template>
            <div x-show="$store.cart.data.count" class="flex flex-col gap-4">
                <div class="flex flex-col gap-2">
                    <span x-text="$store.cart.data.message" class="text-[15px] font-medium"></span>
                    <div class="h-2 overflow-hidden rounded-full bg-tile" aria-hidden="true"><div class="h-full bg-action transition-[width] duration-500" :style="`width:${$store.cart.data.progress}%`"></div></div>
                </div>
                <div class="flex justify-between text-xl font-bold"><span>Ukupno s dostavom</span><span x-text="$store.cart.data.total"></span></div>
                <a href="{{ route('checkout') }}" class="btn bg-action">{{ \App\Services\Payments::isCashOnly() ? 'Naruči i plati pouzećem' : 'Na blagajnu' }}</a>
            </div>
        </section>
    </div>
</header>
