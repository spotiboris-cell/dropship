<x-filament-widgets::widget>
    <x-filament::section :heading="$heading">
        @if (count($rows))
            <div class="adm-list">
                @foreach ($rows as $row)
                    <div>
                        <span style="min-width:0;overflow-wrap:anywhere">@if ($row['url'])<x-filament::link :href="$row['url']" color="gray">{{ $row['name'] }}</x-filament::link>@else{{ $row['name'] }}@endif</span>
                        <span class="adm-list-value">{{ $row['value'] }}<span class="adm-muted" style="display:block;font-weight:400">{{ $row['note'] }}</span></span>
                    </div>
                @endforeach
            </div>
        @else
            <x-admin::empty icon="lucide-package-check" :heading="$empty" />
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
