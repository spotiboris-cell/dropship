<x-mail::message>
# Kupac raskida ugovor

@include('mail.raskid-podaci')

{{ $withdrawal->confirmed_at ? 'Potvrda je poslana kupcu.' : 'Potvrda kupcu nije poslana. Pošalji je ponovno iz administracije.' }} Novac se vraća najkasnije 14 dana od podnošenja izjave.

<x-mail::button :url="\App\Filament\Resources\Withdrawals\WithdrawalResource::getUrl(panel: 'admin')">Otvori raskide ugovora</x-mail::button>
</x-mail::message>
