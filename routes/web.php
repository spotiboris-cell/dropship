<?php

use App\Http\Controllers\CartController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DropshippingWebhookController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\VisitController;
use App\Http\Controllers\WithdrawalController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/kategorije', [CategoryController::class, 'index'])->name('categories');
Route::get('/kategorije/{main}/{sub?}', [CategoryController::class, 'show'])->name('category');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('product');
Route::get('/akcije', [PageController::class, 'sale'])->name('sale');

Route::get('/pretraga', [SearchController::class, 'index'])->name('search');
Route::middleware('throttle:120,1,pretraga')->group(function () {
    Route::get('/pretraga/prijedlozi', [SearchController::class, 'suggest'])->name('search.suggest');
});

Route::get('/kosarica', [CartController::class, 'show'])->name('cart');
Route::post('/kosarica', [CartController::class, 'add'])->name('cart.add');
Route::patch('/kosarica', [CartController::class, 'update'])->name('cart.update');

Route::get('/narudzba', [CheckoutController::class, 'show'])->name('checkout');
Route::post('/narudzba', [CheckoutController::class, 'store'])->middleware('throttle:20,1,narudzba')->name('checkout.store');
Route::get('/narudzba/{token}', [CheckoutController::class, 'done'])->whereUuid('token')->name('checkout.done');
Route::post('/narudzba/{token}/plati', [CheckoutController::class, 'pay'])->whereUuid('token')->middleware('throttle:10,1,placanje')->name('checkout.pay');

// Poruke Stripea i dobavljača. Umjesto CSRF zaštite provjerava se njihov potpis.
Route::withoutMiddleware('web')->group(function () {
    Route::post('/poruke/stripe', StripeWebhookController::class)->name('stripe.webhook');
    Route::post('/poruke/dobavljac/{key}', DropshippingWebhookController::class)->name('dropshipping.webhook');
});

Route::get('/raskid-ugovora', [WithdrawalController::class, 'show'])->name('withdrawal');
Route::post('/raskid-ugovora', [WithdrawalController::class, 'store'])->middleware('throttle:5,1,raskid')->name('withdrawal.store');
Route::get('/raskid-ugovora/{token}', [WithdrawalController::class, 'done'])->whereUuid('token')->name('withdrawal.done');

Route::post('/posjeta', VisitController::class)->middleware('throttle:60,1,posjeta')->name('visit');

Route::get('/info/{slug}', [PageController::class, 'show'])->name('page');
Route::get('/sitemap.xml', [PageController::class, 'sitemap'])->name('sitemap');

Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow:\n\nSitemap: ".route('sitemap')."\n")->header('Content-Type', 'text/plain'))->name('robots');
// Podaci za administraciju kao aplikaciju na telefonu.
Route::get('/admin.webmanifest', ManifestController::class)->name('manifest');

Route::fallback([PageController::class, 'fallback']);
