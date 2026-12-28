<?php

namespace App\Filament\Pages;

use App\Http\Controllers\LatestOrderController;
use App\Models\PushDevice;
use App\Services\PushNotifier;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;
use UnitEnum;

/** Administracija kao aplikacija na telefonu i obavještenja o narudžbama. */
class PhoneApp extends Page
{
    protected static ?string $slug = 'aplikacija';

    protected static ?string $title = 'Aplikacija na telefonu';

    protected static string|UnitEnum|null $navigationGroup = 'Podešavanja';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.phone-app';

    public function mount(): void
    {
        if (! Schema::hasTable('push_devices')) {
            Notification::make()->warning()->title('Prvo klikni „Završi nadogradnju“ na nadzornoj ploči.')->send();
            $this->redirect(Dashboard::getUrl());
        }
    }

    public function enable(string $endpoint): void
    {
        if (! PushNotifier::accepts($endpoint)) {
            Notification::make()->danger()->title('Ovaj preglednik nije podržan. Koristi Chrome, a na iPhoneu Safari.')->send();

            return;
        }

        app(PushNotifier::class)->register(auth()->user(), $endpoint, (string) request()->userAgent());
        Notification::make()->success()->title('Obavještenja su uključena na ovom uređaju.')->send();
    }

    public function test(): void
    {
        $devices = PushDevice::whereBelongsTo(auth()->user())->get();
        Cache::put(LatestOrderController::testKey(auth()->id()), now()->timestamp, 60);

        try {
            $sent = app(PushNotifier::class)->send($devices);
        } catch (Throwable $e) {
            report($e);
            $sent = 0;
        }

        $sent > 0
            ? Notification::make()->success()->title('Probno obavještenje je poslano.')->body('Trebalo bi stići za nekoliko sekundi, na svaki tvoj uređaj s liste.')->send()
            : Notification::make()->danger()->persistent()->title('Obavještenje nije poslano')->body('Isključi i ponovo uključi obavještenja na uređaju. Ako ni tada ne radi, hosting možda ne dozvoljava slanje.')->send();
    }

    public function remove(int $id): void
    {
        PushDevice::whereBelongsTo(auth()->user())->whereKey($id)->delete();
        Notification::make()->success()->title('Uređaj je uklonjen.')->send();
    }

    protected function getViewData(): array
    {
        if (! Schema::hasTable('push_devices')) {
            return ['devices' => collect(), 'key' => ''];
        }

        return [
            'devices' => PushDevice::whereBelongsTo(auth()->user())->latest()->get(),
            'key' => rescue(fn () => app(PushNotifier::class)->publicKey(), ''),
        ];
    }
}
