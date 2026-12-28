@php use App\Models\Setting; @endphp
<dl class="grid w-full max-w-[34em] gap-3 rounded-[28px] bg-tile p-5.5">
    @foreach (array_filter(['Primatelj' => Setting::get('bank_recipient'), 'IBAN' => Setting::get('bank_iban'), 'Banka' => Setting::get('bank_name'), 'Iznos' => \App\Support\Text::km($order->total), 'Poziv na broj' => $order->number]) as $name => $value)
        <div class="flex flex-wrap justify-between gap-x-6"><dt class="text-muted">{{ $name }}</dt><dd class="font-bold [overflow-wrap:anywhere]">{{ $value }}</dd></div>
    @endforeach
</dl>
