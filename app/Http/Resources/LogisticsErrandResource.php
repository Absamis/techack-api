<?php

namespace App\Http\Resources;

use App\Models\LogisticsErrand;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LogisticsErrand
 */
class LogisticsErrandResource extends JsonResource
{
    /**
     * Transform the logistics errand into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user('sanctum') ?? $request->user();
        $canViewCompletionCode = $user !== null && $user->can('viewCompletionCode', $this->resource);

        return [
            'id' => $this->id,
            'errand_id' => $this->errand_id,
            'reference' => $this->reference,
            'user_id' => $this->user_id,
            'vendor_id' => $this->vendor_id,
            'order_id' => $this->order_id,
            'from_location_id' => $this->from_location_id,
            'from_location_name' => $this->from_location_name,
            'to_location_id' => $this->to_location_id,
            'to_location_name' => $this->to_location_name,
            'description' => $this->description,
            'note' => $this->note,
            'service_amount' => $this->service_amount !== null ? (float) $this->service_amount : null,
            'amount_charge' => (float) $this->amount_charge,
            'total_amount' => (float) $this->total_amount,
            'topup_amount' => (float) $this->topup_amount,
            'status' => $this->status?->value,
            'payment_status' => $this->payment_status,
            'payment_reference' => $this->payment_reference,
            'payment_url' => $this->payment_url,
            'completion_code' => $this->when($canViewCompletionCode, $this->completion_code),
            'assigned_runner_request_id' => $this->assigned_runner_request_id,
            'errand_runner' => $this->runner_details,
            'runner_details' => $this->runner_details,
            'runner_requests' => $this->runner_requests ?? [],
            'cancellation_reason' => $this->cancellation_reason,
            'vendor' => $this->whenLoaded('vendor', fn (): ?array => $this->vendor ? [
                'id' => $this->vendor->id,
                'store_name' => $this->vendor->store_name,
                'slug' => $this->vendor->slug,
            ] : null),
            'order' => $this->whenLoaded('order', fn (): ?array => $this->order ? [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'status' => $this->order->status->value,
            ] : null),
            'events' => LogisticsEventResource::collection($this->whenLoaded('events')),
            'confirmed_at' => $this->confirmed_at?->toISOString(),
            'assigned_at' => $this->assigned_at?->toISOString(),
            'started_at' => $this->started_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'canceled_at' => $this->canceled_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
