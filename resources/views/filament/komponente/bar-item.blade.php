@props(['label'])
<div {{ $attributes->class('adm-bar-item') }}><dt>{{ $label }}</dt><dd>{{ $slot }}</dd></div>
