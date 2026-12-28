<x-mail::message>
# Narudžba {{ $order->number }} je na putu

Broj za praćenje pošiljke: **{{ $shipment->tracking_number }}**

@if ($shipment->tracking_url)
<x-mail::button :url="$shipment->tracking_url">Prati pošiljku</x-mail::button>
@endif

Status narudžbe možeš pogledati i [na našoj stranici]({{ route('checkout.done', $order->checkout_token) }}).
</x-mail::message>
