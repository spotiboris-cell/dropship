<?php

use App\Services\Dropshipping\Module;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Dropshipping Agent. Postojeće tablice dobivaju samo nove stupce koji smiju ostati prazni. */
return new class extends Migration
{
    public function up(): void
    {
        // Varijanta je poseban proizvod sa svojom cijenom i zalihom, pa korpa i narudžbe rade kao i do sada.
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('variant_of_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('variant_label')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            // Prazno je kod narudžbi koje se plaćaju pouzećem, kao i do sada.
            $table->string('payment_method', 20)->nullable();
            $table->string('payment_reference')->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_approved')->default(false);
            $table->text('credentials')->nullable();
            $table->string('status', 20)->default('nepovezan');
            $table->string('status_message', 500)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('webhook_at')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 100);
            $table->string('name');
            $table->string('path', 500);
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rule', 20)->nullable();
            $table->timestamps();
            $table->unique(['supplier_id', 'external_id']);
        });

        Schema::create('supplier_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_automatic')->default(false);
            $table->string('status', 20)->default('ceka')->index();
            $table->json('filters');
            $table->json('cursor')->nullable();
            $table->unsignedInteger('wanted')->default(0);
            $table->unsignedInteger('found')->default(0);
            $table->unsignedInteger('queued')->default(0);
            $table->unsignedInteger('processed')->default(0);
            $table->unsignedInteger('imported')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->string('message', 500)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_import_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('supplier_product_id', 100);
            $table->string('sku', 100);

            // Izvorni podaci dobavljača. Mijenja ih samo sinkronizacija.
            $table->string('original_name', 500);
            $table->mediumText('original_description')->nullable();
            $table->json('original_images')->nullable();
            $table->json('original_data')->nullable();

            // Sadržaj za webshop. Prazno znači da još nije pripremljen.
            $table->string('name', 250)->nullable();
            $table->text('description')->nullable();
            $table->string('seo_title', 190)->nullable();
            $table->string('seo_description', 190)->nullable();
            $table->json('keywords')->nullable();
            $table->json('tags')->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();

            $table->string('ship_from', 2)->nullable()->index();
            $table->decimal('shipping_cost', 10, 2)->nullable();
            $table->string('shipping_method')->nullable();
            $table->unsignedSmallInteger('delivery_days_min')->nullable();
            $table->unsignedSmallInteger('delivery_days_max')->nullable();
            $table->boolean('shipping_is_exact')->default(false);
            $table->timestamp('shipping_checked_at')->nullable();

            $table->decimal('rating', 3, 2)->nullable();
            $table->decimal('cost_min', 10, 2)->nullable()->index();
            $table->decimal('price_min', 10, 2)->nullable()->index();
            $table->decimal('margin_min', 6, 2)->nullable()->index();
            $table->unsignedInteger('stock')->default(0)->index();

            $table->string('status', 20)->default('uvezen')->index();
            $table->boolean('is_available')->default(true)->index();
            $table->boolean('needs_reprice')->default(false)->index();
            $table->string('problem', 500)->nullable();
            $table->string('name_key', 64)->nullable()->index();
            $table->string('image_key', 64)->nullable()->index();
            $table->foreignId('duplicate_of_id')->nullable()->constrained('supplier_products')->nullOnDelete();
            $table->unsignedTinyInteger('sync_failures')->default(0);
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('subscribed_at')->nullable();
            $table->timestamps();

            $table->unique(['supplier_id', 'supplier_product_id']);
            $table->unique(['supplier_id', 'sku']);
            $table->index(['status', 'synced_at']);
        });

        Schema::create('supplier_product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('supplier_variant_id', 100);
            $table->string('sku', 100)->index();
            $table->string('label')->nullable();
            $table->string('image', 1000)->nullable();
            $table->unsignedInteger('weight')->nullable();
            $table->decimal('cost_usd', 10, 2);
            $table->json('inventory')->nullable();
            $table->unsignedInteger('stock')->default(0);
            $table->decimal('cost', 10, 2)->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->decimal('profit', 10, 2)->nullable();
            $table->decimal('margin', 6, 2)->nullable();
            $table->boolean('is_active')->default(true);
            // Što je modul zadnje upisao u proizvod. Drugačija vrijednost znači da ju je netko ručno promijenio.
            $table->json('written')->nullable();
            $table->timestamps();
            $table->unique(['supplier_product_id', 'supplier_variant_id'], 'supplier_variant_unique');
        });

        Schema::create('product_price_rules', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 20);
            $table->unsignedBigInteger('scope_id')->default(0);
            $table->decimal('cost_from', 10, 2)->default(0);
            $table->string('type', 10)->default('marza');
            $table->decimal('percent', 6, 2);
            $table->decimal('min_profit', 10, 2)->nullable();
            $table->decimal('min_price', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['scope', 'scope_id', 'cost_from']);
        });

        Schema::create('product_ai_optimizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('ceka')->index();
            $table->string('name', 250)->nullable();
            $table->text('description')->nullable();
            $table->string('seo_title', 190)->nullable();
            $table->string('seo_description', 190)->nullable();
            $table->json('keywords')->nullable();
            $table->json('tags')->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('seo_score')->nullable();
            $table->json('warnings')->nullable();
            $table->string('model', 60)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index(['supplier_product_id', 'id']);
        });

        // Dio narudžbe kupca koji šalje jedan dobavljač iz jedne države.
        Schema::create('dropshipping_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('ship_from', 2);
            $table->string('status', 20)->index();
            $table->json('lines');
            $table->decimal('revenue', 10, 2)->default(0);
            $table->decimal('expected_cost', 10, 2)->default(0);
            $table->decimal('actual_cost', 10, 2)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('retry_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->string('problem', 500)->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'supplier_id', 'ship_from']);
        });

        Schema::create('supplier_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dropshipping_order_id')->constrained()->cascadeOnDelete();
            // Isti broj se šalje pri svakom pokušaju, pa dobavljač ne može napraviti dvije narudžbe.
            $table->string('request_number', 100)->unique();
            $table->string('supplier_order_id', 100)->nullable()->unique();
            $table->string('status', 40)->nullable();
            $table->boolean('is_sandbox')->default(false);
            $table->string('shipping_method')->nullable();
            $table->decimal('amount_usd', 10, 2)->nullable();
            $table->string('tracking_number', 100)->nullable()->index();
            $table->string('tracking_url', 500)->nullable();
            $table->string('tracking_status', 190)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('product_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_product_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 100)->nullable();
            $table->string('field', 40)->index();
            $table->string('old', 500)->nullable();
            $table->string('new', 500)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('supplier_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 30)->index();
            $table->string('level', 10)->default('info')->index();
            $table->string('message', 500);
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('dropshipping_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->json('value')->nullable();
        });

        Schema::create('automation_rules', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->boolean('is_enabled')->default(false);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('dropshipping_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60)->index();
            $table->string('subject')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        // Nove postavke plaćanja. Dok nisu upisane, kupci plaćaju pouzećem kao i do sada.
        foreach (['cash_on_delivery' => ['Plaćanje pouzećem (da ili ne)', 'da'], 'bank_recipient' => ['Uplata na račun: primatelj', null], 'bank_iban' => ['Uplata na račun: IBAN', null], 'bank_name' => ['Uplata na račun: banka i SWIFT', null]] as $key => [$label, $value]) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'label' => $label, 'value' => $value]);
        }
        Cache::forget('settings');

        $now = now();
        DB::table('suppliers')->insert(['key' => 'cj', 'name' => 'CJdropshipping', 'created_at' => $now, 'updated_at' => $now]);

        // Uključeno je samo ono što čuva točnost podataka. Uvoz, AI, objavu i slanje narudžbi uključuje administrator.
        foreach (['cijene', 'sync_cijena', 'sync_zaliha', 'pracenje'] as $key) {
            DB::table('automation_rules')->insert(['key' => $key, 'is_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach ([[0, 40], [20, 35], [50, 30], [100, 25]] as [$from, $percent]) {
            DB::table('product_price_rules')->insert(['scope' => 'globalno', 'cost_from' => $from, 'type' => 'marza', 'percent' => $percent, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Module::forget();
        foreach (['dropshipping_audit_logs', 'automation_rules', 'dropshipping_settings', 'supplier_sync_logs', 'product_sync_logs', 'supplier_orders', 'dropshipping_orders',
            'product_ai_optimizations', 'product_price_rules', 'supplier_product_variants', 'supplier_products', 'supplier_imports', 'supplier_categories', 'suppliers'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::table('settings')->whereIn('key', ['cash_on_delivery', 'bank_recipient', 'bank_iban', 'bank_name'])->delete();
        Cache::forget('settings');
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['payment_method', 'payment_reference', 'paid_at']));
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('variant_of_id');
            $table->dropColumn('variant_label');
        });
    }
};
