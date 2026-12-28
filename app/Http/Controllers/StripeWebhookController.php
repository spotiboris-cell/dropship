<?php

namespace App\Http\Controllers;

use App\Services\Payments;
use Illuminate\Http\Request;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, Payments $payments)
    {
        return response()->noContent($payments->webhook($request) ? 200 : 400);
    }
}
