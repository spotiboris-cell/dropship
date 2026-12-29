@props(['categories'])
{{-- Glavni banner. Slajd koji vodi na kategoriju prikazuje se samo dok je ta kategorija vidljiva. --}}
@php
    $slides = collect([
        ['photo' => 'od-nas-do-tebe', 'alt' => 'Predaja paketa iz ruke u ruku na kućnim vratima', 'title' => ['Od nas', 'do tebe.']],
        ['photo' => 'moda', 'alt' => 'Odjeća u toplim bojama i šešir na vješalici', 'title' => ['Moda za', 'svaki dan.'], 'slug' => 'moda-i-modni-dodaci', 'button' => 'Pogledaj modu'],
        ['photo' => 'dom', 'alt' => 'Svijetli dnevni boravak sa zelenim kaučem i biljkama', 'title' => ['Ljepši dom,', 'manje nereda.'], 'slug' => 'dom-i-organizacija', 'button' => 'Pogledaj za dom'],
    ])->map(fn (array $slide) => $slide + ['category' => isset($slide['slug']) ? $categories->firstWhere('slug', $slide['slug']) : null])
        ->filter(fn (array $slide) => ! isset($slide['slug']) || $slide['category'])->values();
@endphp
<div class="relative overflow-hidden rounded-4xl bg-band text-white" role="region" aria-roledescription="slider" aria-label="Izdvojeno" x-data="slider" @mouseenter="held = true" @mouseleave="held = false" @focusin="held = true" @focusout="held = false">
    <div class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]" x-ref="track" @scroll.passive="track()" @touchstart.passive="playing = false">
        @foreach ($slides as $slide)
            <div class="relative isolate flex aspect-4/5 w-full shrink-0 snap-start flex-col items-start justify-end gap-5 p-7 sm:aspect-2/1 md:gap-7 md:p-12 lg:aspect-9/4" role="group" aria-label="{{ $loop->iteration }} od {{ $loop->count }}" :inert="index !== {{ $loop->index }}">
                <picture>
                    <source media="(min-width: 640px)" srcset="{{ asset("naslovna/{$slide['photo']}.webp") }}">
                    <img src="{{ asset("naslovna/{$slide['photo']}-mobitel.webp") }}" alt="{{ $slide['alt'] }}" {{ $loop->first ? 'fetchpriority=high' : 'loading=lazy' }} class="absolute inset-0 -z-20 size-full object-cover">
                </picture>
                <div @class(['absolute inset-x-0 bottom-0 -z-10 bg-linear-to-t from-band to-transparent', 'h-3/5 via-band/60' => $loop->first, 'h-full via-band/75 via-45% sm:bg-linear-to-tr sm:via-band/65 sm:via-35% sm:to-65%' => ! $loop->first])></div>
                @if ($loop->first)
                    <h1 class="display"><span class="sr-only">{{ \App\Support\Shop::name() }}. </span>{{ $slide['title'][0] }} <br>{{ $slide['title'][1] }}</h1>
                @else
                    <h2 class="display">{{ $slide['title'][0] }} <br>{{ $slide['title'][1] }}</h2>
                    <a href="{{ $slide['category']->url() }}" class="btn bg-white !text-ink">{{ $slide['button'] }}<x-sign name="arrow" size="20" /></a>
                @endif
            </div>
        @endforeach
    </div>
    @if ($slides->count() > 1)
        <div class="absolute right-4 top-4 flex items-center gap-1 rounded-full bg-band/80 p-1 md:bottom-12 md:right-12 md:top-auto" x-cloak x-show="count > 1">
            <button type="button" class="hidden size-11 cursor-pointer place-items-center rounded-full hover:bg-white/15 md:grid" @click="pick(index - 1)" aria-label="Prethodna slika"><x-sign name="arrow" size="20" class="rotate-180" /></button>
            @foreach ($slides as $slide)<button type="button" class="grid h-11 w-7 cursor-pointer place-items-center" @click="pick({{ $loop->index }})" aria-label="Slika {{ $loop->iteration }}" :aria-current="index === {{ $loop->index }}"><span class="block h-2 rounded-full bg-white transition-all" :class="index === {{ $loop->index }} ? 'w-5' : 'w-2 opacity-60'"></span></button>@endforeach
            <button type="button" class="hidden size-11 cursor-pointer place-items-center rounded-full hover:bg-white/15 md:grid" @click="pick(index + 1)" aria-label="Sljedeća slika"><x-sign name="arrow" size="20" /></button>
            <button type="button" class="grid size-11 cursor-pointer place-items-center rounded-full hover:bg-white/15" @click="playing = ! playing" :aria-label="playing ? 'Zaustavi izmjenu slika' : 'Pokreni izmjenu slika'"><x-sign name="pause" size="20" x-show="playing" /><x-sign name="play" size="20" x-show="! playing" /></button>
        </div>
    @endif
</div>
