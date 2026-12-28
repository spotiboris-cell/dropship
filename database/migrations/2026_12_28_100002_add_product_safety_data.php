<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Podaci koje ponuda na internetu mora sadržavati po Uredbi (EU) 2023/988 o općoj sigurnosti proizvoda. */
return new class extends Migration
{
    private const TABLES = ['products', 'supplier_products'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('manufacturer', 500)->nullable();
                $table->string('eu_responsible', 500)->nullable();
                $table->text('safety_warnings')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['manufacturer', 'eu_responsible', 'safety_warnings']));
        }
    }
};
