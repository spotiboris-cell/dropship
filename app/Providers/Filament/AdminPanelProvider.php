<?php

namespace App\Providers\Filament;

use App\Filament\Dropshipping\Widgets\AgentStats;
use App\Filament\Dropshipping\Widgets\BestSellersChart;
use App\Filament\Dropshipping\Widgets\CategoryProfitChart;
use App\Filament\Dropshipping\Widgets\ImportsChart;
use App\Filament\Dropshipping\Widgets\LatestProblems;
use App\Filament\Dropshipping\Widgets\SalesChart;
use App\Filament\InitialAvatar;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\OlxAds;
use App\Filament\Pages\PhoneApp;
use App\Filament\Pages\Visits;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LatestOrderController;
use App\Support\Palette;
use App\Support\Shop;
use Filament\Actions\Action;
use Filament\Actions\View\ActionsIconAlias;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Notifications\View\NotificationsIconAlias;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\View\SupportIconAlias;
use Filament\Tables\Table;
use Filament\Tables\View\TablesIconAlias;
use Filament\View\PanelsIconAlias;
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
    /** Filamentove ugrađene ikone zamijenjene istim skupom koji koristi meni. */
    private const ICONS = [
        PanelsIconAlias::GLOBAL_SEARCH_FIELD => 'lucide-search',
        PanelsIconAlias::PAGES_DASHBOARD_NAVIGATION_ITEM => 'lucide-house',
        PanelsIconAlias::SIDEBAR_COLLAPSE_BUTTON => 'lucide-panel-left-close',
        PanelsIconAlias::SIDEBAR_EXPAND_BUTTON => 'lucide-menu',
        PanelsIconAlias::SIDEBAR_GROUP_COLLAPSE_BUTTON => 'lucide-chevron-up',
        PanelsIconAlias::USER_MENU_PROFILE_ITEM => 'lucide-circle-user',
        PanelsIconAlias::USER_MENU_LOGOUT_BUTTON => 'lucide-log-out',
        PanelsIconAlias::THEME_SWITCHER_LIGHT_BUTTON => 'lucide-sun',
        PanelsIconAlias::THEME_SWITCHER_DARK_BUTTON => 'lucide-moon',
        PanelsIconAlias::THEME_SWITCHER_SYSTEM_BUTTON => 'lucide-monitor',
        SupportIconAlias::BREADCRUMBS_SEPARATOR => 'lucide-chevron-right',
        SupportIconAlias::MODAL_CLOSE_BUTTON => 'lucide-x',
        SupportIconAlias::PAGINATION_FIRST_BUTTON => 'lucide-chevrons-left',
        SupportIconAlias::PAGINATION_PREVIOUS_BUTTON => 'lucide-chevron-left',
        SupportIconAlias::PAGINATION_NEXT_BUTTON => 'lucide-chevron-right',
        SupportIconAlias::PAGINATION_LAST_BUTTON => 'lucide-chevrons-right',
        SupportIconAlias::SECTION_COLLAPSE_BUTTON => 'lucide-chevron-up',
        TablesIconAlias::ACTIONS_FILTER => 'lucide-list-filter',
        TablesIconAlias::ACTIONS_COLUMN_MANAGER => 'lucide-columns-3',
        TablesIconAlias::ACTIONS_GROUP => 'lucide-ellipsis',
        TablesIconAlias::ACTIONS_OPEN_BULK_ACTIONS => 'lucide-ellipsis',
        TablesIconAlias::EMPTY_STATE => 'lucide-inbox',
        TablesIconAlias::HEADER_CELL_SORT_ASC_BUTTON => 'lucide-arrow-up',
        TablesIconAlias::HEADER_CELL_SORT_DESC_BUTTON => 'lucide-arrow-down',
        TablesIconAlias::HEADER_CELL_SORT_BUTTON => 'lucide-arrow-up-down',
        TablesIconAlias::REORDER_HANDLE => 'lucide-grip-vertical',
        TablesIconAlias::SEARCH_FIELD => 'lucide-search',
        ActionsIconAlias::ACTION_GROUP => 'lucide-ellipsis',
        ActionsIconAlias::EDIT_ACTION => 'lucide-pencil',
        ActionsIconAlias::EDIT_ACTION_GROUPED => 'lucide-pencil',
        ActionsIconAlias::VIEW_ACTION => 'lucide-eye',
        ActionsIconAlias::VIEW_ACTION_GROUPED => 'lucide-eye',
        ActionsIconAlias::DELETE_ACTION => 'lucide-trash-2',
        ActionsIconAlias::DELETE_ACTION_GROUPED => 'lucide-trash-2',
        ActionsIconAlias::DELETE_ACTION_MODAL => 'lucide-trash-2',
        ActionsIconAlias::MODAL_CONFIRMATION => 'lucide-circle-alert',
        NotificationsIconAlias::NOTIFICATION_CLOSE_BUTTON => 'lucide-x',
        NotificationsIconAlias::NOTIFICATION_SUCCESS => 'lucide-circle-check',
        NotificationsIconAlias::NOTIFICATION_WARNING => 'lucide-triangle-alert',
        NotificationsIconAlias::NOTIFICATION_DANGER => 'lucide-circle-x',
        NotificationsIconAlias::NOTIFICATION_INFO => 'lucide-info',
    ];

    /** Zajednička pravila za sve tabele u administraciji. */
    public function boot(): void
    {
        Table::configureUsing(fn (Table $table) => $table
            ->stackedOnMobile()
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->extremePaginationLinks()
            ->filtersApplyAction(fn (Action $action) => $action->label('Primijeni filtere'))
            ->filtersTriggerAction(fn (Action $action) => $action->button()->label('Filteri')->color('gray')
                ->extraAttributes(fn () => $table->getActiveFiltersCount() ? [] : ['class' => 'adm-no-badge'])));
    }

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
            ->topbar(false)
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('16rem')
            ->collapsedSidebarWidth('4.25rem')
            ->defaultThemeMode(ThemeMode::Light)
            ->favicon(asset('favicon.svg'))
            ->colors([
                'primary' => Palette::from(config('shop.admin_color')),
                'gray' => Color::Neutral,
                'success' => Palette::from('#2f7d57'),
                'warning' => Palette::from('#b8621b'),
                'danger' => Palette::from('#b23b34'),
                'info' => Palette::from('#40658a'),
            ])
            ->icons(self::ICONS)
            ->navigationGroups([
                NavigationGroup::make('Prodaja'),
                NavigationGroup::make('Katalog'),
                NavigationGroup::make('Dropshipping Agent'),
                // Crta iznad odvaja svakodnevni posao od onoga što se rijetko mijenja.
                NavigationGroup::make('Sadržaj')->extraSidebarAttributes(['class' => 'adm-nav-secondary']),
                NavigationGroup::make('Podešavanja'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->discoverPages(in: app_path('Filament/Dropshipping/Pages'), for: 'App\Filament\Dropshipping\Pages')
            // Ne kroz discoverWidgets, jer bi se pojavili i na glavnoj nadzornoj ploči.
            ->livewireComponents([AgentStats::class, SalesChart::class, ImportsChart::class, CategoryProfitChart::class, BestSellersChart::class, LatestProblems::class])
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
