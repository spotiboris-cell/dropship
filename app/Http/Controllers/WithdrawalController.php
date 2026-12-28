<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Withdrawal;
use App\Services\WithdrawalMessages;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Jednostrani raskid ugovora na stranici (Zakon o zaštiti potrošača, član 81.a). */
class WithdrawalController extends Controller
{
    public function show(Request $request)
    {
        $number = $request->query('narudzba');

        return view('raskid', ['token' => (string) Str::uuid(), 'number' => is_string($number) ? Str::limit($number, 20, '') : '']);
    }

    public function store(Request $request, WithdrawalMessages $messages)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'order_number' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190'],
            'iban' => ['nullable', 'string', 'regex:/^[A-Za-z]{2}\d{2}[A-Za-z0-9 ]{10,34}$/'],
            'items' => ['nullable', 'string', 'max:1000'],
            'token' => ['required', 'uuid'],
        ], [
            'name.*' => 'Upiši ime i prezime.',
            'order_number.*' => 'Upiši broj narudžbe, ili datum i proizvod ako broj nemaš.',
            'email.*' => 'Upiši ispravnu e-mail adresu, na nju šaljemo potvrdu.',
            'iban.*' => 'IBAN nije ispravan. Npr. HR12 1001 0051 8630 0016 0.',
            'items.*' => 'Popis proizvoda može imati najviše 1000 znakova.',
        ]);

        // Izjava vrijedi i kad broj ne prepoznamo. Kupcu se ne otkriva postoji li narudžba.
        $withdrawal = Withdrawal::firstOrCreate(['token' => $data['token']], $data + [
            'order_id' => Order::where('number', ltrim(trim($data['order_number']), '# '))->value('id'),
        ]);

        if ($withdrawal->wasRecentlyCreated) {
            $messages->send($withdrawal);
        }

        return redirect()->route('withdrawal.done', $withdrawal->token);
    }

    public function done(string $token)
    {
        return view('raskid-potvrda', ['withdrawal' => Withdrawal::where('token', $token)->firstOrFail()]);
    }
}
