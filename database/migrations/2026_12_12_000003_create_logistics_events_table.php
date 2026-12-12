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
        Schema::create('logistics_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('logistics_errand_id')->constrained()->cascadeOnDelete();
            $table->string('event');
            $table->string('external_event_id')->nullable()->unique();
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('logistics_events');
    }
};
