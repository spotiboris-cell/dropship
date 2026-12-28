<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->string('visitor', 32)->index();
            $table->string('page', 30);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 60)->nullable();
            $table->string('device', 10);
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
