<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Cart;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function show(Cart $cart)
    {
        return response()->json($cart->summary());
    }

    public function add(Request $request, Cart $cart)
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'quantity' => ['integer', 'min:1', 'max:99']]);
        $cart->add(Product::active()->findOrFail($data['id']), $data['quantity'] ?? 1);

        return response()->json($cart->summary());
    }

    public function update(Request $request, Cart $cart)
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'min:0', 'max:99']]);
        $cart->set(Product::findOrFail($data['id']), $data['quantity']);

        return response()->json($cart->summary());
    }
}
