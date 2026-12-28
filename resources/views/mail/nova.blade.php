<x-mail::message>
# Narudžba {{ $order->number }}

{{ $order->name }}, {{ $order->phone }}<br>
{{ $order->address }}, {{ $order->postal_code }} {{ $order->city }}

@include('mail.stavke')

@if ($order->note)
Napomena: {{ $order->note }}
@endif
</x-mail::message>
