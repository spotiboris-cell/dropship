{{-- Stilovi su u oznakama jer administracija ne koristi CSS trgovine. --}}
<x-filament-panels::page>
    <x-filament::section>
        <p><strong>Automatsko dodavanje: {{ $auto ? 'uključeno' : 'isključeno' }}.</strong>
            Zadnja provjera: {{ $checkedAt ? $checkedAt->format('d. m. Y. H:i') : 'još nije bilo' }}.</p>
        @if ($error)<p role="alert" style="margin-top:.5rem;font-weight:600;color:#dc2626">{{ $error }}</p>@endif
        <p style="margin-top:.5rem;opacity:.75">Novi oglas s OLX-a postaje proizvod s istim nazivom, cijenom, opisom i fotografijama. Kad cijena, fotografija ili kategorija nije sigurna, ili kad kategorije još nema u webshopu, proizvod ostaje skriven i čeka te pod Proizvodi, filter „Za provjeru“.</p>
        @if ($isLate)
            <div style="margin-top:1rem">
                <p style="font-weight:600;color:#b45309">Automatska provjera ne radi. U cPanelu otvori Cron Jobs, izaberi „Twice Per Hour“ i u polje Command zalijepi:</p>
                <code style="display:block;margin-top:.5rem;padding:.75rem;border:1px solid rgba(138,152,165,.4);border-radius:.5rem;overflow-wrap:anywhere;user-select:all">{{ $command }}</code>
            </div>
        @endif
    </x-filament::section>

    @if ($import)
        @php($checked = $import['added'] + $import['linked'] + $import['failed'] + $import['skipped'])
        <x-filament::section :heading="$import['is_done'] ? 'Uvoz je završen' : 'Uvoz traje'">
            @unless ($import['is_done'])
                <div wire:poll.1s.keep-alive="importStep"></div>
                <progress value="{{ $checked }}" max="{{ max(1, $import['total']) }}" aria-label="Napredak uvoza" style="width:100%;height:.75rem;accent-color:{{ config('shop.admin_color') }}"></progress>
            @endunless
            <p>Pregledano: <strong>{{ $checked }} od {{ $import['total'] }}</strong>. Uvezeno: <strong>{{ $import['added'] }}</strong>. Već u webshopu: {{ $import['linked'] }}. Preskočeno: {{ $import['skipped'] }}. Nije uspjelo: {{ $import['failed'] }}.</p>
            @if ($import['is_done'])
                <p style="margin-top:.5rem;opacity:.75">Razlog za svaki preskočeni oglas piše ispod njegovog naziva u listi.</p>
            @else
                <p style="margin:.5rem 0;opacity:.75">Ostavi ovu stranicu otvorenu. Ako je zatvoriš, uvoz nastavlja automatska provjera, ali sporije.</p>
                <x-filament::button color="gray" size="sm" wire:click="stopImport">Zaustavi uvoz</x-filament::button>
            @endif
        </x-filament::section>
    @endif

    @if ($proposals->isNotEmpty())
        <x-filament::section heading="Prijedlozi za kreiranje" description="Ove marke i kategorije postoje na OLX-u, a nema ih u webshopu. Ništa se ne pravi dok ne potvrdiš.">
            <x-slot name="afterHeader">{{ $this->createBrandsAction }}</x-slot>
            <div style="max-height:32rem;overflow-y:auto">
                @foreach ($proposals as $proposal)
                    <div wire:key="prijedlog-{{ $proposal->id }}" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.75rem 1.5rem;padding:.85rem 0;{{ $loop->first ? '' : 'border-top:1px solid rgba(138,152,165,.25)' }}">
                        <div style="flex:1 1 18rem;min-width:0;overflow-wrap:anywhere">
                            <p>{{ $proposal->isBrand() ? 'Nova marka' : 'Nova kategorija' }}: <strong>{{ $proposal->label() }}</strong></p>
                            @if (! $proposal->isBrand())<p style="opacity:.7">Na OLX-u: {{ $proposal->name }}</p>@endif
                            <p style="opacity:.7">{{ $proposal->ads->count() === 1 ? 'Artikal' : 'Artikala '.$proposal->ads->count() }}: {{ $proposal->ads->take(3)->pluck('title')->join(', ') }}{{ $proposal->ads->count() > 3 ? '…' : '' }}</p>
                        </div>
                        <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                            {{ ($this->createProposalAction)(['id' => $proposal->id]) }}
                            {{ ($this->useExistingAction)(['id' => $proposal->id]) }}
                            {{ ($this->rejectProposalAction)(['id' => $proposal->id]) }}
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
