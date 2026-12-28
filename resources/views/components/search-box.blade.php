@props(['value' => '', 'autofocus' => false])
<form action="{{ route('search') }}" x-data="search(@js(route('search.suggest')), @js($value))" @click.outside="open = false" @keydown.escape="open = false" class="relative" role="search">
    <label for="q" class="mb-3 block text-lg font-medium">Šta tražiš?</label>
    <div class="flex items-center gap-3 rounded-full bg-tile pl-5.5 pr-2">
        <x-sign name="search" size="24" />
        <input id="q" name="q" type="search" x-model="term" @input.debounce.200ms="load" @focus="open = hits.length > 0" autocomplete="off" @if($autofocus) autofocus @endif placeholder="Naziv ili šifra proizvoda" class="min-h-17 w-0 flex-1 bg-transparent text-xl outline-0 placeholder:text-muted">
        <button class="grid size-13 cursor-pointer place-items-center rounded-full bg-ink text-white" aria-label="Traži"><x-sign name="arrow" /></button>
    </div>
    <div x-cloak x-show="open" class="absolute inset-x-0 z-20 mt-3 rounded-[28px] bg-white p-2.5 shadow-pop">
        <template x-for="hit in hits" :key="hit.id">
            <a :href="hit.url" class="flex items-center gap-3.5 rounded-2xl p-2 hover:bg-tile focus:bg-tile">
                <img :src="hit.image || '/favicon.svg'" alt="" class="size-15 shrink-0 rounded-2xl bg-tile object-contain p-1">
                <span x-text="hit.name" class="min-w-0 flex-1 font-medium leading-tight"></span><span x-text="hit.price" class="whitespace-nowrap font-bold"></span>
            </a>
        </template>
        <button class="w-full cursor-pointer rounded-2xl p-3 text-left font-semibold text-action hover:bg-tile">Prikaži sve rezultate</button>
    </div>
    <p x-cloak x-show="empty" role="status" class="mt-3">Nema rezultata. Pokušaj s drugim nazivom.</p>
</form>
