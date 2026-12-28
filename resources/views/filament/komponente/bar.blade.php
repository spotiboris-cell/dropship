{{-- Traka stanja iznad stranice. U sredinu idu <x-admin::bar-item>, a dugmad u <x-slot:actions>. --}}
<div {{ $attributes->class('adm-card adm-bar') }}>
    <dl style="display:contents">{{ $slot }}</dl>
    @isset($actions)<div class="adm-bar-actions">{{ $actions }}</div>@endisset
</div>
