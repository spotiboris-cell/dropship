<x-mail::message>
# Hvala, primili smo narudžbu {{ $order->number }}

@if ($order->payment_method === 'racun' && $order->awaitsPayment())
Šaljemo je čim uplata stigne na račun.

Primalac: {{ \App\Models\Setting::get('bank_recipient') }}<br>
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

**Pravo na odustanak.** Od kupovine možeš odustati u roku od {{ \App\Models\Setting::get('return_days', '15') }} dana od preuzimanja paketa, bez objašnjenja. Pošalji pisanu obavijest na {{ \App\Support\Shop::email() }}. Plaćaš samo trošak vraćanja, a plaćeni iznos vraćamo najkasnije 14 dana od prijema obavijesti.

@foreach ($pages as $page)
@if ($loop->first)
Uz narudžbu važe ovi uslovi, sačuvaj ih uz poruku.

@endif
<h2>{{ $page->title }}</h2>
{!! str_replace('href="/', 'href="'.url('/').'/', \App\Support\PageText::html($page)) !!}

@endforeach
</x-mail::message>
