<?php

namespace App\Providers\Filament;

use App\Filament\InitialAvatar;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\OlxAds;
use App\Filament\Pages\PhoneApp;
use App\Filament\Pages\Visits;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LatestOrderController;
use App\Support\Shop;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile()
            ->brandName(Shop::name())
            ->defaultAvatarProvider(InitialAvatar::class)
            ->maxContentWidth(Width::Full)
            ->favicon(asset('favicon.svg'))
            ->colors(['primary' => Color::hex(config('shop.admin_color'))])
            ->navigationGroups(['Prodaja', 'Katalog', 'Sadržaj', 'Podešavanja'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->pages([Dashboard::class, Visits::class, OlxAds::class, PhoneApp::class])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.app-head'))
            ->authenticatedRoutes(function () {
                Route::get('/naljepnice', LabelController::class)->name('labels');
                Route::get('/zadnja-narudzba', LatestOrderController::class)->name('latest-order');
            })
            ->authMiddleware([Authenticate::class]);
    }
}
