<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Kad je trgovina otvorena, www i probna adresa vode na glavnu, da Google vidi samo jednu. */
class MainAddress
{
    public function handle(Request $request, Closure $next)
    {
        $main = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        if (config('shop.test_password') || ! app()->isProduction() || $main === '' || $request->getHost() === $main || ! $request->isMethodSafe()) {
            return $next($request);
        }

        return redirect()->away(rtrim((string) config('app.url'), '/').$request->getRequestUri(), 301);
    }
}
