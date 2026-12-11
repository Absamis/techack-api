<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('sku', 100)->nullable()->after('slug');
            $table->decimal('compare_at_price', 10, 2)->nullable()->after('price');
            $table->json('images')->nullable()->after('image_url');

            $table->unique(['vendor_id', 'sku']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropUnique(['vendor_id', 'sku']);
            $table->dropColumn(['sku', 'compare_at_price', 'images']);
        });
    }
};
