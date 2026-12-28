<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\Text;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Tekst obavještenja. Traži prijavu, a ime kupca ne piše jer se vidi i na zaključanom ekranu. */
class LatestOrderController extends Controller
{
    public static function testKey(int $userId): string
    {
        return "probno-obavjestenje-$userId";
    }

    public function __invoke(Request $request): JsonResponse
    {
        $order = Order::latest('id')->first();
        $test = Cache::get(self::testKey($request->user()->id));

        if (! $order || ($test && $order->created_at->timestamp < $test)) {
            return response()->json(['title' => 'Obavještenja rade', 'body' => 'Ovako će izgledati kad stigne nova narudžba.', 'tag' => 'proba', 'url' => '/admin/orders']);
        }

        return response()->json([
            'title' => "Nova narudžba $order->number",
            'body' => Text::km($order->total).", $order->city. Ukupno novih: ".Order::where('status', OrderStatus::New)->count(),
            'tag' => "narudzba-$order->id",
            'url' => OrderResource::getUrl('view', ['record' => $order], isAbsolute: false),
        ]);
    }
}
