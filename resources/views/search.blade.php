<x-layout :title="$term !== '' ? 'Pretraga: '.$term : 'Pretraga'" noindex>
    <div class="wrap flex flex-col gap-10 pb-20 pt-30 md:pb-28 md:pt-36">
        <h1 class="display">Pretraga</h1>
        <div class="max-w-180"><x-search-box :value="$term" :autofocus="$term === ''" /></div>
        @if ($term !== '')
            @if ($products->isEmpty())
                <p class="max-w-prose text-xl">Za „{{ $term }}“ nema rezultata. Pokušaj s drugim nazivom ili <a class="font-semibold underline" href="{{ route('categories') }}">pogledaj kategorije</a>.</p>
            @else
                <p class="text-muted">Pronađeno: {{ $products->total() }}</p>
                <div class="products">@foreach ($products as $product)<x-card :$product />@endforeach</div>
                {{ $products->links('components.pages') }}
            @endif
        @endif
    </div>
</x-layout>
