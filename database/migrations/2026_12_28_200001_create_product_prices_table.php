<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 10, 2);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('products', function (Blueprint $table) {
            // Najniža cijena u 30 dana prije nego što je počela važiti sadašnja.
            $table->decimal('lowest_price', 10, 2)->nullable()->after('sale_price');
        });

        // Od ovog trenutka se bilježi. Ranije cijene nisu poznate, pa se ne izmišljaju.
        DB::statement("INSERT INTO product_prices (product_id, price, created_at)
            SELECT id, CASE WHEN sale_price > 0 AND sale_price < price THEN sale_price ELSE price END, CURRENT_TIMESTAMP
            FROM products WHERE status = 'aktivan' AND price > 0");
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('lowest_price'));
        Schema::dropIfExists('product_prices');
    }
};
