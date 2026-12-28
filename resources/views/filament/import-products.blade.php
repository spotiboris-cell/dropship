{{-- Zajednički izgled je u public/css/administracija.css, jer administracija ne koristi CSS trgovine. --}}
<x-filament-panels::page>
    <x-filament::section heading="1. Odaberi datoteku" description="Koristi Excel koji dobiješ gumbom „Izvezi u Excel“ na stranici Proizvodi. Artikli kojih nema u datoteci ostaju isti i ništa se ne briše.">
        <form wire:submit="check" style="display:flex;flex-wrap:wrap;gap:1rem;align-items:center">
            <input type="file" wire:model="file" accept=".xlsx" aria-label="Excel datoteka" style="max-width:100%">
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="file, check">Provjeri datoteku</x-filament::button>
            <span wire:loading wire:target="file, check" style="opacity:.7">Pričekaj, čitam datoteku…</span>
        </form>
        @error('file')<p role="alert" style="margin-top:.75rem;color:var(--danger-600);font-weight:600">{{ $message }}</p>@enderror
        <ul style="margin-top:1rem;opacity:.75;list-style:disc;padding-left:1.2rem">
            <li>Artikl se prepoznaje po stupcu Šifra, zato je kod postojećih nemoj mijenjati.</li>
            <li>Za novi artikl dodaj red bez šifre i upiši naziv, cijenu i kategoriju. Šifru dobiva sam.</li>
            <li>Stupce koji ti ne trebaju možeš obrisati, osim stupca Šifra. Ti se podaci tada ne mijenjaju.</li>
            <li>Prije spremanja se sprema kopija svih artikala. Uvozom te kopije vraćaš stare vrijednosti, ali zalihu ispravljaš ručno, da se ne izgube prodaje u međuvremenu.</li>
        </ul>
    </x-filament::section>

    @if ($preview)
        <x-filament::section heading="2. Pregledaj izmjene">
            @if ($preview['errorCount'])
                <p role="alert" style="color:var(--danger-600);font-weight:600">Greške: {{ $preview['errorCount'] }}. Ništa nije spremljeno. Ispravi ih u Excelu, spremi i ponovno odaberi datoteku.</p>
                <ul style="margin-top:.75rem;list-style:disc;padding-left:1.2rem">@foreach ($preview['errors'] as $error)<li style="overflow-wrap:anywhere">{{ $error }}</li>@endforeach</ul>
            @else
                <p><strong>Mijenja se: {{ $preview['updated'] }}. Novih: {{ $preview['created'] }}. Bez izmjena: {{ $preview['unchanged'] }}.</strong></p>
                @foreach ($preview['rows'] as $row)
                    <div style="padding:.6rem 0;overflow-wrap:anywhere;{{ $loop->first ? 'margin-top:.75rem;' : '' }}border-top:1px solid var(--adm-line)">
                        <strong>{{ $row['title'] }}</strong>
                        @foreach ($row['changes'] as $change)<div style="opacity:.8">{{ $change }}</div>@endforeach
                        @foreach ($row['warnings'] as $warning)<div style="color:var(--warning-700);font-weight:600">Provjeri: {{ $warning }}</div>@endforeach
                    </div>
                @endforeach
                @if ($preview['updated'] + $preview['created'] > count($preview['rows']))<p style="margin-top:.75rem;opacity:.7">Prikazano je prvih {{ count($preview['rows']) }}. Spremaju se sve izmjene.</p>@endif
                @if ($checked)
                    <div style="margin-top:1rem"><x-filament::button wire:click="save" wire:loading.attr="disabled" wire:target="save">Spremi izmjene</x-filament::button> <span wire:loading wire:target="save" style="opacity:.7">Spremam…</span></div>
                @endif
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
