<x-layout title="Raskid ugovora" description="Odustani od kupnje na internetu. Potvrda stiže e-mailom." noindex>
    <div class="wrap grid items-start gap-10 pb-20 pt-28 md:pb-28 md:pt-34 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] lg:gap-14">
        <div>
            <h1 class="display mb-6">Raskid ugovora</h1>
            <p class="mb-8 max-w-[34em] text-xl">Od kupnje možeš odustati u roku od {{ \App\Models\Setting::get('return_days', '14') }} dana od preuzimanja paketa, bez navođenja razloga. Potvrdu odmah šaljemo na tvoj e-mail.</p>
            <form method="post" action="{{ route('withdrawal.store') }}" novalidate data-loading="Šaljemo tvoju izjavu" x-data="{ sending: false }" @submit="sending = true" @pageshow.window="sending = false" class="grid grid-cols-6 gap-x-3.5 gap-y-5 rounded-4xl bg-tile p-5 md:p-11">
                @csrf
                <input type="hidden" name="token" value="{{ old('token', $token) }}">
                <x-field name="name" label="Ime i prezime" autocomplete="name" required />
                <x-field name="order_number" label="Broj narudžbe, ili datum i proizvod ako broj nemaš" :value="old('order_number', $number)" required />
                <x-field name="email" label="E-mail za potvrdu" type="email" autocomplete="email" required />
                <x-field name="items" label="Koje proizvode vraćaš? Prazno znači sve." />
                <x-field name="iban" label="IBAN za povrat novca, ako si platio ili platila gotovinom" placeholder="HR" autocomplete="off" />
                <div class="col-span-6 flex flex-col gap-3">
                    <p>Ovime izjavljujem da jednostrano raskidam ugovor o kupnji navedenih proizvoda.</p>
                    @if ($errors->any())<p role="alert" class="font-semibold text-danger">Popuni označena polja.</p>@endif
                    <button :disabled="sending" class="btn min-h-15.5 bg-action text-lg disabled:opacity-60">Potvrdi raskid ugovora</button>
                </div>
            </form>
        </div>
        <div class="flex flex-col gap-4 rounded-4xl bg-sky p-5 md:p-8.5">
            <h2 class="text-[28px] font-bold tracking-tight">Što slijedi</h2>
            <ol class="flex list-decimal flex-col gap-3 pl-5"><li>Na e-mail stiže potvrda s datumom i vremenom.</li><li>Proizvod nam pošalji u roku od 14 dana. Izravni trošak vraćanja plaćaš ti.</li><li>Plaćeni iznos vraćamo najkasnije 14 dana od primitka izjave, a možemo pričekati dok proizvod ne stigne ili dok ne pošalješ dokaz da je poslan.</li></ol>
            <p>Izjavu možeš poslati i na <a href="mailto:{{ \App\Support\Shop::email() }}" class="font-semibold underline">{{ \App\Support\Shop::email() }}</a>.</p>
        </div>
    </div>
</x-layout>
