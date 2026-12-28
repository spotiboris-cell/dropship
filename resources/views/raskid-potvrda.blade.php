<x-layout title="Primili smo raskid ugovora" noindex>
    <div class="wrap flex flex-col items-start gap-6.5 pb-20 pt-28 md:pb-28 md:pt-34">
        <h1 class="display mt-4">Primili smo raskid ugovora.</h1>
        @if ($withdrawal->confirmed_at)
            <p class="max-w-[34em] text-xl">Potvrdu smo poslali na {{ $withdrawal->email }}. Ako je ne vidiš, pogledaj i neželjenu poštu.</p>
        @else
            <p role="alert" class="max-w-[34em] text-xl font-semibold text-danger">Izjava je spremljena, ali potvrdu e-mailom trenutno nismo uspjeli poslati. Ispiši ovu stranicu, a potvrdu šaljemo naknadno.</p>
        @endif
        <p class="rounded-4xl bg-tile p-5 [overflow-wrap:anywhere] md:p-8.5">Ime i prezime: {{ $withdrawal->name }}<br>Narudžba: {{ $withdrawal->order_number }}<br>Proizvodi: {{ $withdrawal->items ?: 'svi iz narudžbe' }}<br>Izjava podnesena: {{ $withdrawal->created_at->format('d. m. Y. H:i:s') }}</p>
        <button type="button" @click="window.print()" class="btn no-print bg-ink">Ispiši</button>
    </div>
</x-layout>
