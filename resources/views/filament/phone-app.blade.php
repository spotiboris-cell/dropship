{{-- Zajednički izgled je u public/css/administracija.css, jer administracija ne koristi CSS trgovine. --}}
<x-filament-panels::page>
    @script
        <script>
            Alpine.data('phoneApp', (key) => ({
                state: 'loading',
                busy: false,
                error: '',
                install: null,

                async init() {
                    addEventListener('beforeinstallprompt', (event) => { event.preventDefault(); this.install = event; });
                    addEventListener('appinstalled', () => { this.install = null; });
                    this.install = window.installPrompt ?? null;

                    const iphone = /iPhone|iPad/.test(navigator.userAgent);
                    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
                        this.state = iphone ? 'iphone' : 'unsupported';
                        return;
                    }
                    if (Notification.permission === 'denied') {
                        this.state = 'denied';
                        return;
                    }
                    const registration = await navigator.serviceWorker.getRegistration('/admin');
                    this.state = Notification.permission === 'granted' && await registration?.pushManager.getSubscription() ? 'on' : 'off';
                },
                async turnOn() {
                    this.busy = true;
                    this.error = '';
                    try {
                        if (await Notification.requestPermission() !== 'granted') {
                            this.state = Notification.permission === 'denied' ? 'denied' : 'off';
                            return;
                        }
                        await navigator.serviceWorker.register('/admin-obavijesti.js', { scope: '/admin' });
                        const registration = await this.ready();
                        const old = await registration.pushManager.getSubscription();
                        await old?.unsubscribe();
                        const bytes = Uint8Array.from(atob(key.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
                        const subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes });
                        await $wire.enable(subscription.endpoint);
                        this.state = 'on';
                    } catch (error) {
                        this.error = 'Nije uspjelo: ' + error.message;
                    } finally {
                        this.busy = false;
                    }
                },
                async turnOff() {
                    const registration = await navigator.serviceWorker.getRegistration('/admin');
                    await (await registration?.pushManager.getSubscription())?.unsubscribe();
                    this.state = 'off';
                },
                async ready() {
                    for (let i = 0; i < 50; i++) {
                        const registration = await navigator.serviceWorker.getRegistration('/admin');
                        if (registration?.active) return registration;
                        await new Promise((done) => setTimeout(done, 200));
                    }
                    throw new Error('preglednik nije pokrenuo obavještenja. Osvježi stranicu i pokušaj ponovo.');
                },
            }));
        </script>
    @endscript

    <div x-data="phoneApp(@js($key))" style="display:grid;gap:1.5rem">
        <x-filament::section heading="1. Dodaj na početni ekran">
            <div x-show="install" x-cloak style="margin-bottom:1rem"><x-filament::button x-on:click="install.prompt()">Instaliraj aplikaciju</x-filament::button></div>
            <p><strong>Android (Chrome):</strong> otvori meni s tri tačkice, pa „Dodaj na početni ekran“ i „Instaliraj“.</p>
            <p style="margin-top:.5rem"><strong>iPhone (Safari, iOS 16.4 ili noviji):</strong> klikni Podijeli, pa „Dodaj na početni ekran“. Zatim otvori aplikaciju s početnog ekrana i tu uključi obavještenja.</p>
            <p style="margin-top:.5rem;opacity:.75">Kod prijave označi „Zapamti me“, da te aplikacija ne odjavljuje svaki dan.</p>
        </x-filament::section>

        <x-filament::section heading="2. Uključi obavještenja" description="Uključuju se posebno na svakom telefonu ili računaru.">
            <div wire:ignore>
                <p x-show="state === 'loading'">Provjeravam ovaj uređaj…</p>
                <p x-show="state === 'on'" x-cloak style="font-weight:600;color:var(--success-700)">Na ovom uređaju su uključena.</p>
                <p x-show="state === 'iphone'" x-cloak>Na iPhoneu prvo dodaj aplikaciju na početni ekran i otvori je odatle.</p>
                <p x-show="state === 'unsupported'" x-cloak>Ovaj preglednik ne podržava obavještenja. Koristi Chrome.</p>
                <p x-show="state === 'denied'" x-cloak>Obavještenja su blokirana za ovu stranicu. Dozvoli ih u postavkama preglednika, pa osvježi stranicu.</p>
                <p x-show="error" x-text="error" x-cloak role="alert" style="font-weight:600;color:var(--danger-600)"></p>
                <div style="display:flex;flex-wrap:wrap;gap:.75rem;margin-top:.75rem">
                    <span x-show="state === 'off'" x-cloak><x-filament::button x-on:click="turnOn()" x-bind:disabled="busy">Uključi na ovom uređaju</x-filament::button></span>
                    <span x-show="state === 'on'" x-cloak><x-filament::button wire:click="test">Pošalji probno obavještenje</x-filament::button></span>
                    <span x-show="state === 'on'" x-cloak><x-filament::button color="gray" x-on:click="turnOff()">Isključi na ovom uređaju</x-filament::button></span>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Moji uređaji">
            @forelse ($devices as $device)
                <div wire:key="uredjaj-{{ $device->id }}" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:.5rem 0">
                    <span>{{ $device->name }}<br><small style="opacity:.7">uključen {{ $device->created_at->format('d. m. Y. H:i') }}</small></span>
                    <x-filament::button size="sm" color="gray" wire:click="remove({{ $device->id }})">Ukloni</x-filament::button>
                </div>
            @empty
                <p>Obavještenja još nisu uključena ni na jednom uređaju.</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-panels::page>
