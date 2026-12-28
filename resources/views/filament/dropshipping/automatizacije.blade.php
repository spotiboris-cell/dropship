@php use App\Models\Dropshipping\AutomationRule; @endphp
@include('filament.dropshipping.cron')
<x-filament::section>
    @foreach (AutomationRule::ALL as $key => [$name, $text])
        @php($rule = $rules[$key] ?? null)
        <div wire:key="auto-{{ $key }}" class="adm-row" style="flex-wrap:wrap;justify-content:space-between;gap:.75rem 1.5rem;padding:.9rem 0;{{ $loop->first ? '' : 'border-top:1px solid var(--adm-line)' }}">
            <div style="flex:1 1 18rem;min-width:0">
                <strong>{{ $name }}</strong>
                <p class="adm-muted">{{ $text }}@if ($rule?->is_enabled && $rule->last_run_at) Zadnji rad: {{ $rule->last_run_at->diffForHumans() }}.@endif</p>
                @if ($rule?->is_enabled && isset($hints[$key]))<p style="margin-top:.25rem"><x-admin::status tone="warning">{{ $hints[$key] }}</x-admin::status></p>@endif
            </div>
            <div class="adm-row"><x-admin::status :tone="$rule?->is_enabled ? 'success' : 'neutral'">{{ $rule?->is_enabled ? 'Uključeno' : 'Isključeno' }}</x-admin::status>{{ ($this->toggleAction)(['key' => $key]) }}</div>
        </div>
    @endforeach
</x-filament::section>
