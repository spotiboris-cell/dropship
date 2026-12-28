<x-mail::message>
# {{ $title }}

{{ $text }}

<x-mail::button :url="url('/admin')">Otvori administraciju</x-mail::button>
</x-mail::message>
