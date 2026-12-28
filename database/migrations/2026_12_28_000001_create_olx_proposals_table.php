<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olx_proposals', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('key', 190);
            $table->string('name', 500);
            $table->string('status', 20)->default('ceka')->index();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['type', 'key']);
        });

        Schema::table('olx_ads', function (Blueprint $table) {
            $table->string('olx_category', 500)->nullable();
            $table->string('olx_brand', 100)->nullable();
            $table->foreignId('brand_proposal_id')->nullable()->constrained('olx_proposals')->nullOnDelete();
            $table->foreignId('category_proposal_id')->nullable()->constrained('olx_proposals')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('olx_ads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('brand_proposal_id');
            $table->dropConstrainedForeignId('category_proposal_id');
            $table->dropColumn(['olx_category', 'olx_brand']);
        });
        Schema::dropIfExists('olx_proposals');
    }
};
