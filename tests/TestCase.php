<?php

namespace Tests;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function product(array $data = [], ?string $code = null): Product
    {
        static $n = 0;
        $n++;
        $product = Product::create($data + [
            'name' => "Baterija test $n", 'slug' => "baterija-test-$n", 'sku' => "T-$n",
            'price' => 50, 'stock' => 5, 'status' => 'aktivan',
        ]);
        $main = Category::firstOrCreate(['slug' => 'laptop', 'parent_id' => null], ['name' => 'Laptop']);
        $sub = Category::firstOrCreate(['slug' => 'baterije', 'parent_id' => $main->id], ['name' => 'Baterije']);
        $product->categories()->attach($sub, ['is_primary' => true]);
        if ($code) {
            $product->codes()->create(['code' => $code]);
        }

        return $product->refresh();
    }

    protected function user(string $role): User
    {
        $user = new User(['name' => $role, 'email' => "$role@primjer.test", 'password' => 'lozinka-za-test']);
        $user->role = $role;
        $user->save();

        return $user;
    }
}
