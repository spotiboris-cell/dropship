<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Page;
use App\Services\Cart;
use BladeUI\Icons\Factory as IconFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Cart::class, fn ($app) => new Cart($app['session.store']));

        // Ikone administracije: datoteka resources/svg/lucide/truck.svg zove se 'lucide-truck'.
        $this->callAfterResolving(IconFactory::class, fn (IconFactory $icons) => $icons->add('lucide', ['path' => resource_path('svg/lucide'), 'prefix' => 'lucide']));
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        // Dijelovi stranica administracije, npr. <x-admin::status>.
        Blade::anonymousComponentPath(resource_path('views/filament/komponente'), 'admin');

        View::composer('components.site-header', fn ($view) => $view->with(
            'menu', Category::whereNull('parent_id')->where('is_visible', true)->orderBy('position')->get()->each->setRelation('parent', null)
        ));
        View::composer('components.site-footer', fn ($view) => $view->with(
            'pages', Page::where('is_published', true)->orderBy('position')->get(['title', 'slug'])
        ));
        View::composer('checkout', fn ($view) => $view->with(
            'terms', Page::where('slug', 'uslovi-kupovine')->where('is_published', true)->exists()
        ));
    }
}
