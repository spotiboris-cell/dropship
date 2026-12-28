<?php

namespace App\Http\Controllers;

use App\Support\Shop;
use Illuminate\Http\JsonResponse;

/** Naziv i ikone administracije kad se doda na početni ekran telefona. */
class ManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $icon = fn (string $file, int $size) => ['src' => "/aplikacija/$file", 'sizes' => "{$size}x{$size}", 'type' => 'image/png'];

        return response()->json([
            'id' => '/admin',
            'name' => Shop::name().' administracija',
            'short_name' => Shop::name(),
            'lang' => 'hr',
            'start_url' => '/admin/orders',
            'scope' => '/admin',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#ffffff',
            'icons' => [$icon('ikona-192.png', 192), $icon('ikona-512.png', 512), $icon('ikona-puna-512.png', 512) + ['purpose' => 'maskable']],
        ])->header('Content-Type', 'application/manifest+json');
    }
}
