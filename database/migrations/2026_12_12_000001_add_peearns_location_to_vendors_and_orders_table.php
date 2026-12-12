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
        Schema::table('vendors', function (Blueprint $table): void {
            $table->unsignedBigInteger('peearns_location_id')->nullable()->after('country');
            $table->string('peearns_location_name')->nullable()->after('peearns_location_id');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('peearns_location_id')->nullable()->after('shipping_country');
            $table->string('peearns_location_name')->nullable()->after('peearns_location_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table): void {
            $table->dropColumn(['peearns_location_id', 'peearns_location_name']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['peearns_location_id', 'peearns_location_name']);
        });
    }
};
