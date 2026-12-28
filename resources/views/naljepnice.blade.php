@use('App\Support\Text')
<!doctype html>
<html lang="bs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $orders->count() === 1 ? 'Naljepnica '.$orders[0]->number : 'Naljepnice' }}</title>
    <style>
        @page { size: {{ $sheet ? 'A4' : '100mm 150mm' }}; margin: 0; }
        * { box-sizing: border-box; margin: 0; }
        body { background: #e9edf0; color: #000; font: 11pt/1.3 Arial, Helvetica, sans-serif; }
        nav { position: sticky; top: 0; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; padding: 12px 16px; background: #22262b; color: #fff; }
        nav a, nav button { padding: 10px 16px; border: 1px solid #fff; border-radius: 99px; background: none; color: #fff; font: inherit; text-decoration: none; cursor: pointer; }
        nav button, nav [aria-current] { background: #fff; color: #22262b; font-weight: bold; }
        nav p { flex-basis: 100%; font-size: 10pt; }
        .sheet { margin: 16px auto; background: #fff; }
        .label { display: flex; flex-direction: column; width: 100mm; height: 150mm; padding: 5mm; overflow: hidden; }
        .a4 { display: grid; grid-template-columns: 105mm 105mm; grid-template-rows: 148.5mm 148.5mm; width: 210mm; height: 297mm; }
        .a4 .label { width: 105mm; height: 148.5mm; border: 1px dashed #999; }
        .small { display: block; font-size: 8pt; letter-spacing: .04em; text-transform: uppercase; }
        .part { padding: 2.5mm 0; border-bottom: 1.5pt solid #000; overflow-wrap: anywhere; }
        .part:first-child { padding-top: 0; }
        .to { flex: 1; min-height: 0; overflow: hidden; font-size: 14pt; }
        .to strong { display: block; font-size: 17pt; line-height: 1.15; }
        .cod { display: flex; justify-content: space-between; align-items: center; font-size: 20pt; font-weight: bold; }
        .cod .small { font-size: 10pt; }
        .foot { display: flex; justify-content: space-between; padding-top: 2.5mm; }
        .note { max-height: 18mm; overflow: hidden; font-size: 9pt; }
        @media screen { .sheet { width: fit-content; } main { overflow-x: auto; padding: 0 8px; } }
        @media print {
            nav { display: none; }
            body { background: none; }
            .sheet { margin: 0; break-after: page; }
            .sheet:last-child { break-after: auto; }
        }
    </style>
</head>
<body>
    <nav>
        <button type="button" onclick="print()">Štampaj</button>
        @foreach ([['10 × 15 cm', null, ! $sheet], ['A4, četiri na listu', 'a4', $sheet]] as [$name, $format, $current])
            <a href="{{ route('filament.admin.labels', array_filter(['narudzbe' => implode(',', $ids), 'format' => $format])) }}" @if ($current) aria-current="true" @endif>{{ $name }}</a>
        @endforeach
        <a href="{{ App\Filament\Resources\Orders\OrderResource::getUrl() }}">Narudžbe</a>
        <p>Pri štampanju izaberi veličinu papira {{ $sheet ? 'A4' : '100 × 150 mm' }}, razmjeru 100 % i bez margina.</p>
    </nav>
    <main>
        @foreach ($orders->chunk($sheet ? 4 : 1) as $page)
            <div class="sheet {{ $sheet ? 'a4' : '' }}">
                @foreach ($page as $order)
                    <section class="label">
                        <div class="part"><span class="small">Pošiljalac</span><strong>{{ $sender['name'] }}</strong><br>{{ $sender['address'] }}<br>Tel. {{ $sender['phone'] }}</div>
                        <div class="part to"><span class="small">Primalac</span><strong>{{ $order->name }}</strong>{{ $order->address }}<br><b>{{ $order->postal_code }} {{ $order->city }}</b><br>Tel. <b>{{ $order->phone }}</b></div>
                        <div class="part cod"><span class="small">{{ $order->paid_at ? 'Plaćeno, otkupnina' : 'Otkupnina' }}</span>{{ Text::km($order->paid_at ? 0 : $order->total) }}</div>
                        @if ($order->note)<div class="part note"><span class="small">Napomena kupca</span>{{ $order->note }}</div>@endif
                        <div class="foot"><span>Narudžba <b>{{ $order->number }}</b></span><span>{{ (int) $order->items_sum_quantity }} kom.</span><span>{{ $order->created_at->format('d. m. Y.') }}</span></div>
                    </section>
                @endforeach
            </div>
        @endforeach
    </main>
</body>
</html>
