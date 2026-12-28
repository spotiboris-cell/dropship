<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Probna verzija: ulaz samo s lozinkom, bez indeksiranja. */
class TestVersion
{
    public function handle(Request $request, Closure $next)
    {
        $password = (string) config('shop.test_password');

        if ($password === '') {
            return $next($request);
        }

        $response = hash_equals($password, (string) $request->getPassword())
            ? $next($request)
            : response('Za probnu verziju trebaš lozinku.', 401, [
                'WWW-Authenticate' => 'Basic realm="Probna verzija", charset="UTF-8"',
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
