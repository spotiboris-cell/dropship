<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Visit;
use App\Support\Place;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Broji posjete bez kolačića i bez upisivanja IP adrese. */
class VisitCounter
{
    public const DIRECT = 'Direktno';

    private const BOTS = '/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|preview|facebookexternalhit|monitor|uptime|curl|wget|python|scrapy|axios|okhttp|go-http/i';

    private const PAGES = ['home', 'categories', 'category', 'product', 'sale', 'search', 'cart', 'checkout', 'checkout.done', 'page'];

    /** Dio domene => naziv na grafu. */
    private const SOURCES = [
        'google' => 'Google', 'bing' => 'Bing', 'yahoo' => 'Yahoo', 'duckduckgo' => 'DuckDuckGo', 'facebook' => 'Facebook', 'instagram' => 'Instagram',
        'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'olx' => 'OLX', 'viber' => 'Viber', 'chatgpt' => 'ChatGPT',
    ];

    public function record(Request $request): void
    {
        $agent = (string) $request->userAgent();
        $address = $request->string('adresa')->limit(2000, '')->toString();

        if ($agent === '' || preg_match(self::BOTS, $agent) || ! str_starts_with($address, '/')) {
            return;
        }

        $url = Request::create('http://'.$request->getHost().'/'.ltrim($address, '/'));
        try {
            $route = Route::getRoutes()->match($url);
        } catch (HttpException) {
            return;
        }

        if (! in_array($route->getName(), self::PAGES, true)) {
            return;
        }

        $visitor = $this->visitor($request->ip().'|'.$agent);
        $isFirst = Visit::where('visitor', $visitor)->doesntExist();
        Visit::create([
            'visitor' => $visitor,
            'page' => $route->getName(),
            'product_id' => $route->getName() === 'product' ? Product::where('slug', $route->parameter('slug'))->value('id') : null,
            'source' => $isFirst ? $this->source($url, $request) : null,
            'device' => $this->device($agent),
        ] + ($isFirst ? rescue(fn () => Place::find($request->ip()), []) : []));

        if (random_int(1, 500) === 1) {
            Visit::where('created_at', '<', now()->subYears(2))->limit(5000)->delete();
        }
    }

    /** Ključ je slučajan i važi jedan dan, pa se posjetilac kasnije ne može prepoznati ni povezati s IP adresom. */
    private function visitor(string $identity): string
    {
        $name = 'posjete-'.today()->toDateString();
        Cache::add($name, Str::random(40), now()->endOfDay());

        return substr(hash_hmac('sha256', $identity, (string) Cache::get($name)), 0, 32);
    }

    private function source(Request $url, Request $request): string
    {
        if ($url->query->has('gclid')) {
            return 'Google oglas';
        }

        $campaign = $url->query->all()['utm_source'] ?? null;
        if (is_string($campaign) && preg_match('/^[\pL\pN ._-]{1,60}$/u', $campaign)) {
            return $this->name(mb_strtolower($campaign)) ?? mb_strtolower($campaign);
        }

        if ($url->query->has('fbclid')) {
            return 'Facebook';
        }

        $host = mb_strtolower((string) parse_url($request->string('izvor')->limit(2000, '')->toString(), PHP_URL_HOST));
        $host = preg_replace('/^(www|m|l|lm)\./', '', $host);

        return match (true) {
            $host === '', $host === preg_replace('/^www\./', '', $request->getHost()) => self::DIRECT,
            default => $this->name($host) ?? Str::limit($host, 60, ''),
        };
    }

    private function name(string $text): ?string
    {
        foreach (self::SOURCES as $part => $name) {
            if (preg_match("/(^|[.])$part([.]|$)/", $text)) {
                return $name;
            }
        }

        return null;
    }

    private function device(string $agent): string
    {
        return match (true) {
            (bool) preg_match('/ipad|tablet|android(?!.*mobile)/i', $agent) => 'Tablet',
            (bool) preg_match('/mobile|iphone|android/i', $agent) => 'Telefon',
            default => 'Računalo',
        };
    }
}
