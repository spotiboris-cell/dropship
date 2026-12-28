@php use App\Support\Text; use App\Models\Dropshipping\SupplierImport; @endphp
<x-filament-panels::page>
    @include('filament.dropshipping.cron')
    @if (! $isConnected)
        <x-filament::section><x-admin::empty heading="Dobavljač još nije povezan" icon="lucide-unplug" text="Upiši CJ API ključ, pa se vrati ovdje."><x-filament::button tag="a" :href="\App\Filament\Dropshipping\Pages\SuppliersPage::getUrl()">Poveži dobavljača</x-filament::button></x-admin::empty></x-filament::section>
    @else
        <form wire:submit="search">
            {{ $this->form }}
            <div style="margin-top:1rem"><x-filament::button type="submit" icon="lucide-eye" wire:target="search">Pregledaj prije uvoza</x-filament::button></div>
        </form>
        <div wire:loading.block wire:target="search"><x-filament::section heading="Tražim kod dobavljača…"><x-admin::skeleton :lines="5" /></x-filament::section></div>
        @if ($preview !== null)
            <div wire:loading.remove wire:target="search">
                <x-filament::section heading="Pregled" :description="'Pronađeno: '.number_format($preview['total'], 0, ',', '.').($preview['is_partial'] ? ' i više' : '').'. Još ništa nije uvezeno.'">
                    @if ($preview['items'] === [])
                        <x-admin::empty heading="Nema rezultata" icon="lucide-package-search" text="Promijeni ključnu riječ ili ukloni neki filter." />
                    @else
                        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(10.5rem,1fr));gap:1rem">
                            @foreach ($preview['items'] as $item)
                                <label wire:key="p-{{ $item['id'] }}" class="adm-card" style="display:flex;flex-direction:column;gap:.5rem;padding:.75rem;cursor:{{ $item['is_known'] ? 'default' : 'pointer' }};opacity:{{ $item['is_known'] ? '.6' : '1' }}">
                                    <span style="display:flex;justify-content:space-between;align-items:center;min-height:1.5rem">
                                        @if ($item['is_known'])<x-admin::status tone="success">Uvezen</x-admin::status>@else<x-filament::input.checkbox wire:model="selected" value="{{ $item['id'] }}" aria-label="Označi {{ $item['name'] }}" />@endif
                                    </span>
                                    @if ($item['image'])<img src="{{ $item['image'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" style="width:100%;aspect-ratio:1;object-fit:contain;border-radius:.5rem;background:#fff">@endif
                                    <span style="font-weight:500;line-height:1.3;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden">{{ $item['name'] }}</span>
                                    <span class="adm-muted" style="overflow-wrap:anywhere">{{ $item['sku'] }}</span>
                                    @if (($item['listed'] ?? null) !== null)<span class="adm-muted">Objavljen {{ number_format($item['listed'], 0, ',', '.') }} puta</span>@endif
                                    <span style="margin-top:auto;display:flex;justify-content:space-between;gap:.5rem"><strong>{{ $item['cost'] === null ? '—' : ($rate ? Text::km(\App\Services\Dropshipping\ExchangeRate::toShop($item['cost'])) : number_format($item['cost'], 2, ',', '.').' $') }}</strong>@if ($item['stock'] !== null)<span class="adm-muted">{{ number_format($item['stock'], 0, ',', '.') }} kom.</span>@endif</span>
                                </label>
                            @endforeach
                        </div>
                        <div class="adm-row" style="margin-top:1.25rem;flex-wrap:wrap;justify-content:space-between">
                            <span class="adm-row" style="flex-wrap:wrap"><x-filament::button wire:click="importSelected" icon="lucide-check">Uvezi označene</x-filament::button>{{ $this->importAllAction }}</span>
                            <span class="adm-row">
                                <x-filament::button color="gray" size="sm" icon="lucide-chevron-left" wire:click="search({{ $previewPage - 1 }})" :disabled="$previewPage <= 1">Prethodna</x-filament::button>
                                <span class="adm-muted">Stranica {{ $previewPage }}</span>
                                <x-filament::button color="gray" size="sm" icon="lucide-chevron-right" icon-position="after" wire:click="search({{ $previewPage + 1 }})" :disabled="$previewPage >= $preview['pages']">Sljedeća</x-filament::button>
                            </span>
                        </div>
                    @endif
                </x-filament::section>
            </div>
        @endif
    @endif

    <x-filament::section heading="Zadnji uvozi" icon="lucide-history">
        @if ($isBusy)<div wire:poll.5s></div>@endif
        @forelse ($imports as $import)
            <div wire:key="uvoz-{{ $import->id }}" style="padding:.9rem 0;{{ $loop->first ? '' : 'border-top:1px solid var(--adm-line)' }}">
                <div class="adm-row" style="flex-wrap:wrap;justify-content:space-between">
                    <span style="flex:1 1 16rem;min-width:0;overflow-wrap:anywhere"><strong>{{ isset($import->filters['ids']) ? 'Odabrani proizvodi: '.count($import->filters['ids']) : (($import->filters['keyword'] ?? '') ?: 'Uvoz po filterima') }}</strong> <span class="adm-muted">{{ $import->is_automatic ? 'automatski, ' : '' }}{{ $import->created_at->format('d. m. Y. H:i') }}</span></span>
                    <span class="adm-row">
                        <x-admin::status :tone="['info' => 'info', 'success' => 'success', 'danger' => 'danger'][SupplierImport::COLORS[$import->status]] ?? 'neutral'" :busy="$import->isOpen()">{{ SupplierImport::LABELS[$import->status] }}</x-admin::status>
                        @if ($import->isOpen())<x-filament::button size="xs" color="gray" wire:click="stop({{ $import->id }})">Zaustavi</x-filament::button>
                        @elseif (in_array($import->status, [SupplierImport::STOPPED, SupplierImport::FAILED], true))<x-filament::button size="xs" color="gray" wire:click="resume({{ $import->id }})">Nastavi</x-filament::button>@endif
                    </span>
                </div>
                @if ($import->isOpen())<x-admin::progress label="Napredak" :value="$import->processed" :max="max($import->queued, min($import->wanted, $import->found))" style="margin-top:.6rem" />@endif
                <p class="adm-muted" style="margin-top:.35rem">Novih {{ $import->imported }} od {{ $import->wanted }}, preskočenih {{ $import->skipped }}, neuspjelih {{ $import->failed }}.@if ($import->status === SupplierImport::DONE && $import->imported < $import->wanted) <strong>Nedostaje {{ $import->wanted - $import->imported }}</strong>{{ isset($import->filters['ids']) ? '.' : ', jer za ove filtere nije pronađeno više novih proizvoda.' }}@endif@if ($import->message) {{ $import->message }}@endif</p>
            </div>
        @empty
            <x-admin::empty heading="Još nema uvoza" text="Pretraži dobavljača i označi prve proizvode." />
        @endforelse
    </x-filament::section>
    <x-filament-actions::modals />
</x-filament-panels::page>
