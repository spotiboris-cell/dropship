<x-mail::message>
# Hvala, primili smo narudžbu {{ $order->number }}

@if ($order->payment_method === 'racun' && $order->awaitsPayment())
Šaljemo je čim uplata stigne na račun.

Primatelj: {{ \App\Models\Setting::get('bank_recipient') }}<br>
IBAN: {{ \App\Models\Setting::get('bank_iban') }}<br>
Iznos: {{ \App\Support\Text::km($order->total) }}<br>
Poziv na broj: {{ $order->number }}
@elseif ($order->paid_at)
Narudžba je plaćena i pripremamo je za slanje. Status možeš pogledati [na našoj stranici]({{ route('checkout.done', $order->checkout_token) }}).
@else
Paket stiže za {{ \App\Support\Shop::deliveryTime() }} radnim danom. Plaćaš kuriru.
@endif

@include('mail.stavke')

Šaljemo na: {{ $order->name }}, {{ $order->address }}, {{ $order->postal_code }} {{ $order->city }}

Pitanja? Nazovi {{ \App\Support\Shop::phone() }} ili odgovori na ovu poruku.

**Pravo na jednostrani raskid.** Od kupnje možeš odustati u roku od {{ \App\Models\Setting::get('return_days', '14') }} dana od preuzimanja paketa, bez navođenja razloga. Klikni na [Raskid ugovora]({{ route('withdrawal', ['narudzba' => $order->number]) }}) ili pošalji jasnu izjavu na {{ \App\Support\Shop::email() }}. Plaćaš samo izravni trošak vraćanja, a plaćeni iznos vraćamo najkasnije 14 dana od primitka izjave.

@foreach ($pages as $page)
@if ($loop->first)
Uz narudžbu vrijede ovi uvjeti, spremi ih uz poruku.

@endif
<h2>{{ $page->title }}</h2>
{!! str_replace('href="/', 'href="'.url('/').'/', \App\Support\PageText::html($page)) !!}

@endforeach
</x-mail::message>
