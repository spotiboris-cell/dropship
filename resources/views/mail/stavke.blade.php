<x-mail::table>
| Proizvod | Količina | Iznos |
|:---------|:--------:|------:|
@foreach ($order->items as $item)
| {{ str_replace('|', '/', $item->name) }} ({{ $item->sku }}) | {{ $item->quantity }} | {{ \App\Support\Text::km($item->total) }} |
@endforeach
| Dostava | | {{ \App\Support\Text::km($order->delivery_fee) }} |
| **Ukupno** | | **{{ \App\Support\Text::km($order->total) }}** |
</x-mail::table>
