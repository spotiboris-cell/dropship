{{-- Upozorenje dok hosting ne pokreće agenta svake minute. --}}
@unless (\App\Services\Dropshipping\Scheduler::isRunning())
    <x-filament::section icon="lucide-triangle-alert" icon-color="warning" heading="Agent još ne radi u pozadini" collapsible>
        <p>Uvoz, sinkronizacija i slanje narudžbi čekaju jedan zadatak na hostingu. U cPanelu otvori <strong>Cron Jobs</strong>, izaberi <strong>Once Per Minute</strong> i u polje Command zalijepi:</p>
        <code style="display:block;margin-top:.5rem;padding:.75rem;border:1px solid var(--adm-line-strong);border-radius:.5rem;overflow-wrap:anywhere;user-select:all">{{ \App\Support\HostingCron::php() }} {{ base_path('artisan') }} shop:dropshipping &gt;/dev/null 2&gt;&amp;1</code>
        <p class="adm-muted" style="margin-top:.5rem">Poruka nestaje čim se zadatak prvi put pokrene.</p>
    </x-filament::section>
@endunless
