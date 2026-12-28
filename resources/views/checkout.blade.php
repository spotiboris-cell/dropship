<x-layout title="Narudžba" noindex>
    <div class="wrap pb-20 pt-28 md:pb-28 md:pt-34">
        <h1 class="display mb-8 md:mb-12">Gdje šaljemo?</h1>
        @if ($cart['count'] === 0)
            <p class="mb-6 text-xl">Korpa je prazna.</p><a href="{{ route('categories') }}" class="btn bg-ink">Pogledaj kategorije</a>
        @else
            <form method="post" action="{{ route('checkout.store') }}" novalidate data-loading="Šaljemo tvoju narudžbu" x-data="{ sending: false }" @submit="sending = true" @cart-changed.window="location.reload()" @pageshow.window="sending = false" class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] lg:gap-14">
                @csrf
                <input type="hidden" name="token" value="{{ old('token', $token) }}">
                <div class="grid grid-cols-6 gap-x-3.5 gap-y-5 rounded-4xl bg-tile p-5 md:p-11">
                    <x-field name="name" label="Ime i prezime" autocomplete="name" required />
                    <x-field name="phone" label="Telefon" type="tel" autocomplete="tel" placeholder="{{ config('shop.country') === 'HR' ? 'npr. 091 123 4567' : 'npr. 065 123 456' }}" required />
                    <x-field name="address" label="Ulica i broj" autocomplete="street-address" required />
                    <x-field name="postal_code" label="Poštanski broj" class="col-span-3" autocomplete="postal-code" inputmode="numeric" placeholder="{{ config('shop.country') === 'HR' ? '10000' : '78000' }}" required />
                    <x-field name="city" label="Mjesto" class="col-span-3" autocomplete="address-level2" required />
                    <x-field name="email" label="E-mail, ako želiš potvrdu" type="email" autocomplete="email" />
                    <x-field name="note" label="Napomena za kurira" />
                    @if (count($methods) > 1)
                        <fieldset class="col-span-6 flex flex-col gap-2.5"><legend class="mb-1.5 font-semibold">Kako plaćaš?</legend>
                            @foreach ($methods as $method => $label)
                                <label class="flex min-h-14.5 items-center gap-3.5 rounded-[20px] border-2 border-white bg-white px-5 text-lg has-checked:border-ink"><input type="radio" name="payment_method" value="{{ $method }}" @checked(old('payment_method', array_key_first($methods)) === $method) class="size-5 accent-ink">{{ $label }}</label>
                            @endforeach
                            @error('payment_method')<span class="text-[15px] font-medium text-danger">{{ $message }}</span>@enderror
                        </fieldset>
                    @endif
                </div>
                <div class="flex flex-col gap-5 rounded-4xl bg-sky p-5 md:p-8.5">
                    <h2 class="text-[28px] font-bold tracking-tight">Tvoja narudžba</h2>
                    @foreach ($cart['lines'] as $line)
                        <div class="flex items-center gap-3.5"><img src="{{ $line['image'] ?? '/favicon.svg' }}" alt="" class="size-21 shrink-0 rounded-[22px] bg-white object-contain p-1.5"><div class="min-w-0 flex-1"><span class="block font-medium leading-tight">{{ $line['name'] }}</span>Količina: {{ $line['quantity'] }}</div><span class="whitespace-nowrap font-bold">{{ $line['total'] }}</span></div>
                    @endforeach
                    <div class="flex flex-col gap-2 border-t-2 border-ink pt-4.5"><div class="flex justify-between"><span>Proizvodi</span><b>{{ $cart['subtotal'] }}</b></div><div class="flex justify-between"><span>Dostava</span><b>{{ $cart['delivery'] }}</b></div><div class="flex justify-between pt-2 text-2xl font-bold tracking-tight"><span>{{ array_keys($methods) === ['pouzece'] ? 'Plaćaš kuriru' : 'Ukupno' }}</span><span>{{ $cart['total'] }}</span></div></div>
                    @error('cart')<p role="alert" class="font-semibold text-danger">{{ $message }}</p>@enderror
                    @if ($methods === [])<p role="alert" class="font-semibold text-danger">Ove proizvode trenutno nije moguće platiti. Nazovi {{ \App\Support\Shop::phone() }}.</p>@endif
                    @if ($errors->any() && ! $errors->has('cart'))<p role="alert" class="font-semibold text-danger">Popuni označena polja.</p>@endif
                    <button @if ($methods === []) disabled @else :disabled="sending" @endif class="btn min-h-15.5 bg-action text-lg disabled:opacity-60">Potvrdi narudžbu</button>
                    <p class="text-base">@if (array_keys($methods) === ['pouzece'])Narudžbom se obavezuješ da kuriru platiš {{ $cart['total'] }}. Plaćanje je samo pouzećem.@else Narudžbom se obavezuješ da platiš {{ $cart['total'] }}.@endif@if ($terms) Potvrdom prihvataš <a href="{{ route('page', 'uslovi-kupovine') }}" class="underline">uslove kupovine</a>.@endif</p>
                </div>
            </form>
        @endif
    </div>
</x-layout>
