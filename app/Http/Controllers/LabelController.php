<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Setting;
use App\Support\Shop;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Naljepnice za pakete. Adresa je unutar administracije, pa traži prijavu. */
class LabelController extends Controller
{
    /** Koliko naljepnica se otvara odjednom. */
    public const LIMIT = 100;

    public function __invoke(Request $request): View
    {
        $ids = array_slice(array_filter(explode(',', $request->string('narudzbe')->toString()), 'ctype_digit'), 0, self::LIMIT);
        $orders = Order::whereKey($ids)->withSum('items', 'quantity')->orderBy('id')->get();
        abort_if($orders->isEmpty(), 404);

        return view('naljepnice', [
            'orders' => $orders,
            'ids' => $orders->modelKeys(),
            'sheet' => $request->string('format')->toString() === 'a4',
            'sender' => ['name' => Setting::get('company'), 'address' => Setting::get('address'), 'phone' => Shop::phone()],
        ]);
    }
}
