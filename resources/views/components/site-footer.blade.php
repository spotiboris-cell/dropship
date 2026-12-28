<footer class="bg-ink text-white">
    <div class="wrap flex flex-col gap-14 pb-8 pt-12 md:pt-22">
        <x-logo class="h-13 w-auto self-start md:h-16" />
        <div class="flex flex-wrap gap-x-18 gap-y-10">
            <div class="flex grow-[999] basis-85 flex-col gap-1">
                <h2 class="text-3xl font-bold tracking-tight md:text-[42px]">Trebaš pomoć?</h2>
                <a href="{{ \App\Support\Shop::phoneLink() }}" class="text-3xl font-bold tracking-tight md:text-[42px]">{{ \App\Support\Shop::phone() }}</a>
                <a href="mailto:{{ \App\Support\Shop::email() }}" class="mt-3 text-soft">{{ \App\Support\Shop::email() }}</a>
                <span class="text-soft">{{ \App\Models\Setting::get('hours') }}</span>
            </div>
            <div><h2 class="mb-2 font-semibold">Kupnja</h2><a class="foot" href="{{ route('categories') }}">Sve kategorije</a><a class="foot" href="{{ route('sale') }}">Akcije</a></div>
            <div><h2 class="mb-2 font-semibold">Informacije</h2>
                @foreach ($pages as $page)
                    <a class="foot" href="{{ route('page', $page->slug) }}">{{ $page->title }}</a>
                @endforeach
                <a class="foot font-semibold" href="{{ route('withdrawal') }}">Raskid ugovora</a>
            </div>
        </div>
        <div class="flex flex-wrap justify-between gap-x-6 gap-y-1 text-[15px] text-soft"><span>{{ \App\Models\Setting::get('company') }}</span><span>{{ \App\Models\Setting::get('address') }}</span></div>
    </div>
</footer>
