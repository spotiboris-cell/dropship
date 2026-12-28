<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Redirect;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function show(string $slug)
    {
        return view('page', ['page' => Page::where('slug', $slug)->where('is_published', true)->firstOrFail()]);
    }

    public function sale()
    {
        return view('sale', ['products' => Product::active()->discounted()->with('mainImage')->orderBy('name')->paginate(24)]);
    }

    public function sitemap()
    {
        // Zaglavlje nije u predlošku jer ga neki hostinzi čitaju kao PHP (short_open_tag).
        $xml = view('sitemap', [
            'categories' => Category::where('is_visible', true)->with('parent')->get(),
            'products' => Product::active()->select(['id', 'slug', 'updated_at'])->get(),
            'pages' => Page::where('is_published', true)->get(),
        ])->render();

        return response('<?xml version="1.0" encoding="UTF-8"?>'."\n".$xml)->header('Content-Type', 'application/xml');
    }

    /** Stare adrese dobijaju trajno preusmjerenje, sve ostalo je 404. */
    public function fallback(Request $request)
    {
        $redirect = Redirect::where('from', '/'.ltrim($request->path(), '/'))->first();

        return $redirect ? redirect($redirect->to, 301) : abort(404);
    }
}
