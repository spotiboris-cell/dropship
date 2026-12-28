@include('filament.dropshipping.cron')
<x-admin::bar>
    <x-admin::bar-item label="U prodaji">{{ number_format($live, 0, ',', '.') }}</x-admin::bar-item>
    <x-admin::bar-item label="Čeka provjeru">{{ number_format($due, 0, ',', '.') }}</x-admin::bar-item>
    <x-admin::bar-item label="Neuspjele provjere"><x-admin::status :tone="$failing ? 'warning' : 'success'">{{ $failing }}</x-admin::status></x-admin::bar-item>
    <x-admin::bar-item label="Zadnja provjera">{{ $last ? \Illuminate\Support\Carbon::parse($last)->diffForHumans() : 'Još nije bila' }}</x-admin::bar-item>
</x-admin::bar>
@if ($days)<p><x-admin::status tone="warning">Uz trenutnu kvotu svaki proizvod se provjeri otprilike svakih {{ $days < 1 ? max(1, (int) ceil($days * 24)).' h' : number_format($days, 1, ',', '.').' dana' }}. Trenutne obavijesti dobavljača (ekran Dobavljači) javljaju promjene zalihe bez čekanja, a promjene same cijene otkriva samo ova provjera.</x-admin::status></p>@endif
