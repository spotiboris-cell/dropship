<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            // Isti obrazac poslan dva puta daje jednu izjavu.
            $table->uuid('token')->unique();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_number');
            $table->string('name');
            $table->string('email');
            $table->string('iban', 40)->nullable();
            $table->text('items')->nullable();
            // Kad je kupcu poslana potvrda i kad je trgovina riješila povrat.
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawals');
    }
};
