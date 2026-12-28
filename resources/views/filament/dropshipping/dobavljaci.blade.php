<x-filament-panels::page>
    @foreach ($suppliers as $supplier)
        @php([$tone, $text] = match ($supplier->status) { 'povezan' => ['success', 'Povezan'], 'greska' => ['danger', 'Greška u vezi'], default => ['neutral', 'Nije povezan'] })
        <x-filament::section :heading="$supplier->name" icon="lucide-factory" wire:key="dobavljac-{{ $supplier->id }}">
            <x-slot name="afterHeader"><x-admin::status :tone="$tone">{{ $text }}</x-admin::status></x-slot>
            @if ($supplier->status_message)<p role="alert" style="margin-bottom:1rem;color:var(--danger-600);overflow-wrap:anywhere">{{ $supplier->status_message }}</p>@endif
            @if ($hasEnvKey)<p class="adm-muted" style="margin-bottom:1rem">Koristi se ključ iz datoteke .env na serveru. On ima prednost pred ključem upisanim ovdje.</p>@endif
            <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(11rem,1fr));gap:1rem">
                @foreach ([
                    'Uvezeni proizvodi' => number_format($supplier->products_count, 0, ',', '.'),
                    'Kategorije' => number_format($supplier->categories_count, 0, ',', '.'),
                    'Sinkronizacija' => $supplier->is_active ? 'Uključena' : 'Zaustavljena',
                    'Automatske narudžbe' => $supplier->is_approved ? 'Odobrene' : 'Traže odobrenje',
                    'Trenutne obavijesti' => $supplier->webhook_at ? 'Uključene '.$supplier->webhook_at->format('d. m. Y.') : 'Isključene',
                    'Zadnja provjera veze' => $supplier->checked_at?->diffForHumans() ?? 'Još nije bila',
                ] as $name => $value)
                    <div><dt class="adm-muted">{{ $name }}</dt><dd style="font-weight:600">{{ $value }}</dd></div>
                @endforeach
            </dl>
            @if ($supplier->key === 'cj' && $supplier->isConnected())
                <x-admin::progress label="Preostali dnevni API bodovi" :value="$quota->left()" :max="$quota->perDay()" style="margin-top:1.25rem" />
                <p class="adm-muted" style="margin-top:.35rem">Procjena agenta. Bodovi se dopunjuju cijeli dan, a dio je uvijek rezerviran za narudžbe.</p>
            @endif
            <div class="adm-row" style="margin-top:1.25rem;flex-wrap:wrap">
                @unless ($hasEnvKey){{ ($this->connectAction)(['id' => $supplier->id]) }}@endunless
                {{ ($this->checkAction)(['id' => $supplier->id]) }}
                @if ($supplier->isConnected())
                    {{ ($this->loadCategoriesAction)(['id' => $supplier->id]) }}
                    @if ($isHttps){{ ($this->webhookAction)(['id' => $supplier->id]) }}@endif
                @endif
                {{ ($this->approveAction)(['id' => $supplier->id]) }}
                {{ ($this->activeAction)(['id' => $supplier->id]) }}
            </div>
        </x-filament::section>
    @endforeach
    <p class="adm-muted">Novi dobavljač se dodaje u kodu kao zaseban modul. Uvoz, cijene, sinkronizacija i narudžbe za njega rade isto.</p>
    <x-filament-actions::modals />
</x-filament-panels::page>
