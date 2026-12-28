<x-mail::message>
# Narudžba {{ $order->number }}

{{ $order->name }}, {{ $order->phone }}<br>
{{ $order->address }}, {{ $order->postal_code }} {{ $order->city }}

@if ($order->payment_method)
Plaćanje: {{ \App\Services\Payments::LABELS[$order->payment_method] ?? $order->payment_method }}{{ $order->paid_at ? ', plaćeno' : '' }}
@endif

@include('mail.stavke')

@if ($order->note)
Napomena: {{ $order->note }}
@endif
</x-mail::message>
