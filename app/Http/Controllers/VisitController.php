<?php

namespace App\Http\Controllers;

use App\Services\VisitCounter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class VisitController extends Controller
{
    public function __invoke(Request $request, VisitCounter $counter): Response
    {
        // Statistika nikad ne smije smetati kupcu, ni dok nadogradnja baze nije završena.
        if (! $request->user()) {
            rescue(fn () => $counter->record($request), report: fn (Throwable $e) => ! str_contains($e->getMessage(), 'visits'));
        }

        return response()->noContent();
    }
}
