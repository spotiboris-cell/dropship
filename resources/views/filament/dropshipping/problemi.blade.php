<x-filament-widgets::widget>
    <x-filament::section heading="Zadnja upozorenja" description="U zadnjih 7 dana">
        <x-slot name="afterHeader"><x-filament::link :href="$url">Svi događaji</x-filament::link></x-slot>
        @forelse ($logs as $log)
            <div style="display:flex;flex-wrap:wrap;gap:.25rem 1rem;padding:.6rem 0;{{ $loop->first ? '' : 'border-top:1px solid var(--adm-line)' }}">
                <x-admin::status :tone="$log->level === 'error' ? 'danger' : 'warning'">{{ \App\Models\Dropshipping\SupplierSyncLog::TYPES[$log->type] ?? $log->type }}</x-admin::status>
                <span style="flex:1 1 16rem;min-width:0;overflow-wrap:anywhere">{{ $log->message }}</span>
                <span class="adm-muted">{{ $log->created_at->diffForHumans() }}</span>
            </div>
        @empty
            <x-admin::empty heading="Sve radi kako treba" icon="lucide-circle-check" text="Nema grešaka ni upozorenja." />
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
