@php use App\Support\Text; @endphp
<x-layout title="Hvala na narudžbi" noindex>
    <div class="wrap grid items-start gap-10 pb-20 pt-28 md:pb-28 md:pt-34 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] lg:gap-16">
        <div class="flex flex-col items-start gap-6.5">
            <h1 class="display mt-4">Hvala, primili smo narudžbu.</h1>
            <p class="max-w-[34em] text-xl">Broj narudžbe je {{ $order->number }}. Paket stiže za {{ \App\Support\Shop::deliveryTime() }} radnim danom. Pripremi {{ Text::km($order->total) }} za kurira.</p>
            <a href="{{ route('home') }}" class="btn bg-ink">Natrag na početnu</a>
        </div>
        <div class="flex flex-col gap-5 rounded-4xl bg-tile p-5 md:p-8.5">
            <h2 class="text-[28px] font-bold tracking-tight">Šaljemo na</h2>
            <p class="[overflow-wrap:anywhere]">{{ $order->name }}<br>{{ $order->address }}<br>{{ $order->postal_code }} {{ $order->city }}<br>{{ $order->phone }}</p>
            @foreach ($order->items as $item)<div class="flex items-center gap-3.5"><img src="{{ $item->product?->imageUrl() ?? '/favicon.svg' }}" alt="" class="size-21 shrink-0 rounded-[22px] bg-white object-contain p-1.5"><div class="min-w-0 flex-1"><span class="block font-medium leading-tight">{{ $item->name }}</span>Količina: {{ $item->quantity }}</div><span class="whitespace-nowrap font-bold">{{ Text::km($item->total) }}</span></div>@endforeach
            <p>Nešto nije točno? Nazovi <a href="{{ \App\Support\Shop::phoneLink() }}" class="font-semibold underline">{{ \App\Support\Shop::phone() }}</a>.</p>
            <p>Ako se predomisliš, možeš odustati: <a href="{{ route('withdrawal', ['narudzba' => $order->number]) }}" class="font-semibold underline">Raskid ugovora</a>.</p>
        </div>
    </div>
</x-layout>
