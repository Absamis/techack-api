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
        Schema::table('order_items', function (Blueprint $table): void {
            $table->string('tracking_number', 120)->nullable()->after('fulfillment_status');
            $table->string('carrier', 120)->nullable()->after('tracking_number');
            $table->text('cancellation_reason')->nullable()->after('carrier');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['tracking_number', 'carrier', 'cancellation_reason']);
        });
    }
};
