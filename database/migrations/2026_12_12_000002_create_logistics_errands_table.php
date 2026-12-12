<?php

use App\Enums\ErrandStatus;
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
        Schema::create('logistics_errands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('errand_id')->nullable()->unique();
            $table->unsignedBigInteger('peearns_internal_id')->nullable();
            $table->string('reference')->unique();
            $table->string('idempotency_key')->unique();
            $table->unsignedBigInteger('from_location_id');
            $table->string('from_location_name')->nullable();
            $table->unsignedBigInteger('to_location_id');
            $table->string('to_location_name')->nullable();
            $table->string('description');
            $table->text('note')->nullable();
            $table->decimal('service_amount', 12, 2)->nullable();
            $table->decimal('amount_charge', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('topup_amount', 12, 2)->default(0);
            $table->string('status')->default(ErrandStatus::Pending->value)->index();
            $table->string('payment_status')->default('pending')->index();
            $table->string('payment_reference')->nullable()->index();
            $table->text('payment_url')->nullable();
            $table->string('completion_code', 32)->nullable();
            $table->unsignedBigInteger('assigned_runner_request_id')->nullable();
            $table->json('runner_details')->nullable();
            $table->json('runner_requests')->nullable();
            $table->json('raw_payload')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['vendor_id', 'status']);
            $table->index(['order_id', 'vendor_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('logistics_errands');
    }
};
