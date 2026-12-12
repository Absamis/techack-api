<?php

namespace App\Services;

use App\Enums\ErrandStatus;
use App\Enums\OrderStatus;
use App\Models\LogisticsErrand;
use App\Models\LogisticsEvent;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Models\Vendor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LogisticsErrandService
{
    public function __construct(
        public PeearnsService $peearnsService,
        public VendorOrderService $vendorOrderService,
    ) {}

    /**
     * Create a standalone Peearns delivery errand for a customer or vendor.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createStandaloneErrand(User $user, array $payload, ?Vendor $vendor = null): LogisticsErrand
    {
        $reference = 'PRN-'.now()->format('Ymd').'-'.strtoupper(Str::random(8));
        $idempotencyKey = (string) Str::uuid();
        $serviceAmount = isset($payload['service_amount']) ? (float) $payload['service_amount'] : null;

        $amountCharge = isset($payload['amount_charge'])
            ? (float) $payload['amount_charge']
            : $this->resolveChargeFromQuote(
                (int) $payload['from_location_id'],
                (int) $payload['to_location_id'],
                $serviceAmount
            );

        $peearnsPayload = [
            'from_location' => (int) $payload['from_location_id'],
            'to_location' => (int) $payload['to_location_id'],
            'description' => (string) $payload['description'],
            'note' => $payload['note'] ?? null,
            'service_amount' => $serviceAmount,
            'amount_charge' => $amountCharge,
            'reference' => $reference,
            'idempotency_key' => $idempotencyKey,
            'callback_url' => $payload['callback_url'] ?? config('services.peearns.callback_url'),
            'narration' => $payload['narration'] ?? "HACKIT Delivery ({$reference})",
        ];

        $responseData = $this->peearnsService->createErrand($peearnsPayload);

        return $this->persistCreatedErrand(
            user: $user,
            vendor: $vendor,
            order: null,
            payload: $payload,
            reference: $reference,
            idempotencyKey: $idempotencyKey,
            amountCharge: $amountCharge,
            responseData: $responseData,
        );
    }

    /**
     * Dispatch a vendor's items in a marketplace order through Peearns.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    public function dispatchOrderViaPeearns(Vendor $vendor, Order $order, array $payload): LogisticsErrand
    {
        $existingActive = LogisticsErrand::query()
            ->where('order_id', $order->id)
            ->where('vendor_id', $vendor->id)
            ->whereNotIn('status', [ErrandStatus::Canceled->value, ErrandStatus::Failed->value])
            ->first();

        if ($existingActive !== null) {
            throw ValidationException::withMessages([
                'order' => ["An active Peearns errand ({$existingActive->errand_id}) already exists for this order."],
            ]);
        }

        $fromLocationId = (int) ($payload['from_location_id'] ?? $vendor->peearns_location_id ?? 0);
        $toLocationId = (int) ($payload['to_location_id'] ?? $order->peearns_location_id ?? 0);

        if ($fromLocationId <= 0 || $toLocationId <= 0) {
            throw ValidationException::withMessages([
                'location' => ['Both pickup (vendor) and drop-off (customer) Peearns location IDs are required.'],
            ]);
        }

        $vendorItems = $order->items()->where('vendor_id', $vendor->id)->get();
        if ($vendorItems->isEmpty()) {
            throw ValidationException::withMessages([
                'order' => ['No items belonging to your store were found in this order.'],
            ]);
        }

        $itemsSummary = $vendorItems
            ->map(fn (OrderItem $item): string => "{$item->quantity}x {$item->product_name}")
            ->implode(', ');

        $reference = 'PRN-ORD-'.$order->id.'-'.strtoupper(Str::random(6));
        $idempotencyKey = (string) Str::uuid();
        $serviceAmount = isset($payload['service_amount']) ? (float) $payload['service_amount'] : null;

        $amountCharge = isset($payload['amount_charge'])
            ? (float) $payload['amount_charge']
            : $this->resolveChargeFromQuote($fromLocationId, $toLocationId, $serviceAmount);

        $description = $payload['description'] ?? "Order {$order->order_number} pickup from {$vendor->store_name}";
        $note = $payload['note'] ?? "Items: {$itemsSummary}. Recipient: {$order->customer_name} ({$order->customer_phone})";

        $responseData = $this->peearnsService->createErrand([
            'from_location' => $fromLocationId,
            'to_location' => $toLocationId,
            'description' => $description,
            'note' => $note,
            'service_amount' => $serviceAmount,
            'amount_charge' => $amountCharge,
            'reference' => $reference,
            'idempotency_key' => $idempotencyKey,
            'callback_url' => $payload['callback_url'] ?? config('services.peearns.callback_url'),
            'narration' => "Order {$order->order_number} Delivery",
        ]);

        $errand = $this->persistCreatedErrand(
            user: $vendor->user,
            vendor: $vendor,
            order: $order,
            payload: [
                'from_location_id' => $fromLocationId,
                'from_location_name' => $payload['from_location_name'] ?? $vendor->peearns_location_name,
                'to_location_id' => $toLocationId,
                'to_location_name' => $payload['to_location_name'] ?? $order->peearns_location_name,
                'description' => $description,
                'note' => $note,
                'service_amount' => $serviceAmount,
            ],
            reference: $reference,
            idempotencyKey: $idempotencyKey,
            amountCharge: $amountCharge,
            responseData: $responseData,
        );

        // Attach Peearns tracking number to vendor's order items
        if ($errand->errand_id !== null) {
            OrderItem::query()
                ->where('order_id', $order->id)
                ->where('vendor_id', $vendor->id)
                ->update([
                    'carrier' => 'Peearns',
                    'tracking_number' => $errand->errand_id,
                ]);
        }

        return $errand;
    }

    /**
     * Refresh errand state from Peearns API and sync local order items if linked.
     */
    public function syncErrandFromPeearns(LogisticsErrand $errand): LogisticsErrand
    {
        if (! $errand->errand_id) {
            return $errand;
        }

        $details = $this->peearnsService->getErrandDetails($errand->errand_id);

        return $this->applyPeearnsErrandPayload($errand, $details);
    }

    /**
     * Verify a Peearns payment transaction and refresh the associated errand.
     */
    public function verifyPayment(string $reference): LogisticsErrand
    {
        $errand = LogisticsErrand::query()
            ->where('payment_reference', $reference)
            ->orWhere('reference', $reference)
            ->firstOrFail();

        $txData = $this->peearnsService->verifyPayment($reference);

        if (($txData['status'] ?? null) === 'successful') {
            $errand->update(['payment_status' => 'paid']);

            if ($errand->errand_id !== null) {
                $errand = $this->syncErrandFromPeearns($errand);
            }
        }

        return $errand->fresh(['events', 'order', 'vendor']);
    }

    /**
     * Update errand status on Peearns (ongoing or canceled) and persist locally.
     */
    public function updateStatus(LogisticsErrand $errand, string $status, ?string $reason = null): LogisticsErrand
    {
        $details = $this->peearnsService->updateErrandStatus((string) $errand->errand_id, $status);

        if ($reason !== null && $status === 'canceled') {
            $errand->cancellation_reason = $reason;
        }

        return $this->applyPeearnsErrandPayload($errand, $details);
    }

    /**
     * Assign or reject a runner request on a Peearns errand and refresh details.
     */
    public function updateRunner(LogisticsErrand $errand, int $requestId, string $status): LogisticsErrand
    {
        $runnerPayload = $this->peearnsService->updateRunnerOnErrand((string) $errand->errand_id, $requestId, $status);

        $synced = $this->syncErrandFromPeearns($errand);

        // If Peearns has not populated errand_runner on immediate read yet, retain the accepted runner payload
        if ($status === 'assigned' && $synced->runner_details === null) {
            $synced->update([
                'status' => ErrandStatus::Assigned,
                'assigned_runner_request_id' => isset($runnerPayload['id']) ? (int) $runnerPayload['id'] : $requestId,
                'runner_details' => $runnerPayload !== [] ? $runnerPayload : ['id' => $requestId, 'errand_run_status' => 'assigned'],
                'assigned_at' => $synced->assigned_at ?? now(),
            ]);

            $synced = $synced->fresh(['events', 'order', 'vendor']);
            $this->syncLinkedMarketplaceOrder($synced);
        }

        return $synced;
    }

    /**
     * Top up an active Peearns errand budget.
     *
     * @return array{errand: LogisticsErrand, payment_details: array<string, mixed>}
     */
    public function topup(LogisticsErrand $errand, float $amount, ?string $callbackUrl = null): array
    {
        $data = $this->peearnsService->topupErrand(
            (string) $errand->errand_id,
            $amount,
            $callbackUrl ?? config('services.peearns.callback_url')
        );

        $details = is_array($data['errand_details'] ?? null) ? $data['errand_details'] : $data;
        $updated = $this->applyPeearnsErrandPayload($errand, $details);

        $paymentDetails = is_array($data['payment_details'] ?? null) ? $data['payment_details'] : [];

        return [
            'errand' => $updated,
            'payment_details' => $paymentDetails,
        ];
    }

    /**
     * Process an incoming verified Peearns webhook event idempotently.
     *
     * @param  array<string, mixed>  $body
     */
    public function handleWebhook(string $event, array $body): ?LogisticsErrand
    {
        $payload = is_array($body['payload'] ?? null) ? $body['payload'] : [];
        $externalEventId = isset($payload['_id']) ? (string) $payload['_id'] : null;
        $timestamp = isset($payload['timestamp']) ? Carbon::parse((string) $payload['timestamp']) : now();
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        if ($externalEventId !== null && LogisticsEvent::query()->where('external_event_id', $externalEventId)->exists()) {
            return null;
        }

        if (str_starts_with($event, 'chat.')) {
            return $this->handleChatWebhook($event, $externalEventId, $timestamp, $data);
        }

        $publicErrandId = isset($data['errand_id']) ? (string) $data['errand_id'] : null;
        $reference = isset($data['reference']) ? (string) $data['reference'] : null;

        $errand = LogisticsErrand::query()
            ->when($publicErrandId !== null, fn ($q) => $q->where('errand_id', $publicErrandId))
            ->when($publicErrandId === null && $reference !== null, fn ($q) => $q->where('reference', $reference))
            ->first();

        if ($errand === null) {
            return null;
        }

        return DB::transaction(function () use ($errand, $event, $externalEventId, $timestamp, $data): LogisticsErrand {
            $updated = $this->applyPeearnsErrandPayload($errand, $data);

            LogisticsEvent::query()->create([
                'logistics_errand_id' => $updated->id,
                'event' => $event,
                'external_event_id' => $externalEventId,
                'payload' => $data,
                'occurred_at' => $timestamp,
            ]);

            return $updated;
        });
    }

    /**
     * Resolve an initial charge amount from Peearns' quote endpoint.
     */
    private function resolveChargeFromQuote(int $fromLocationId, int $toLocationId, ?float $serviceAmount): float
    {
        $quote = $this->peearnsService->getQuote($fromLocationId, $toLocationId, $serviceAmount);

        $total = (float) ($quote['amount'] ?? 0)
            + (float) ($quote['service_charge'] ?? 0)
            + (float) ($quote['charges'] ?? 0);

        if ($total <= 0 && $serviceAmount !== null) {
            return $serviceAmount;
        }

        return round($total, 2);
    }

    /**
     * Persist a newly created Peearns errand and log its initial creation event.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $responseData
     */
    private function persistCreatedErrand(
        User $user,
        ?Vendor $vendor,
        ?Order $order,
        array $payload,
        string $reference,
        string $idempotencyKey,
        float $amountCharge,
        array $responseData,
    ): LogisticsErrand {
        $details = is_array($responseData['errand_details'] ?? null) ? $responseData['errand_details'] : [];
        $paymentDetails = is_array($responseData['payment_details'] ?? null) ? $responseData['payment_details'] : [];

        $paymentUrl = $paymentDetails['payment_url'] ?? null;
        $paymentRef = $paymentDetails['reference'] ?? $reference;
        $isFree = $amountCharge <= 0 || $paymentDetails === [];

        $fromLoc = is_array($details['from_location'] ?? null) ? $details['from_location'] : [];
        $toLoc = is_array($details['to_location'] ?? null) ? $details['to_location'] : [];

        $statusValue = $details['status'] ?? null;
        $status = ErrandStatus::tryFrom((string) $statusValue) ?? ErrandStatus::Pending;

        $errand = LogisticsErrand::query()->create([
            'user_id' => $user->id,
            'vendor_id' => $vendor?->id,
            'order_id' => $order?->id,
            'errand_id' => isset($details['errand_id']) ? (string) $details['errand_id'] : null,
            'peearns_internal_id' => isset($details['id']) ? (int) $details['id'] : null,
            'reference' => $reference,
            'idempotency_key' => $idempotencyKey,
            'from_location_id' => (int) $payload['from_location_id'],
            'from_location_name' => $payload['from_location_name'] ?? ($fromLoc['name'] ?? null),
            'to_location_id' => (int) $payload['to_location_id'],
            'to_location_name' => $payload['to_location_name'] ?? ($toLoc['name'] ?? null),
            'description' => (string) $payload['description'],
            'note' => $payload['note'] ?? null,
            'service_amount' => isset($payload['service_amount']) ? (float) $payload['service_amount'] : null,
            'amount_charge' => $amountCharge,
            'total_amount' => (float) ($details['total_amount'] ?? $amountCharge),
            'topup_amount' => (float) ($details['topup_amount'] ?? 0),
            'status' => $status,
            'payment_status' => $isFree ? 'not_required' : 'pending',
            'payment_reference' => $paymentRef,
            'payment_url' => $paymentUrl,
            'completion_code' => $details['completion_code'] ?? null,
            'raw_payload' => $responseData,
        ]);

        LogisticsEvent::query()->create([
            'logistics_errand_id' => $errand->id,
            'event' => 'errand.created',
            'payload' => $responseData,
            'occurred_at' => now(),
        ]);

        return $errand->fresh(['events', 'order', 'vendor']);
    }

    /**
     * Apply a Peearns errand payload to the local record and sync marketplace order statuses if linked.
     *
     * @param  array<string, mixed>  $data
     */
    private function applyPeearnsErrandPayload(LogisticsErrand $errand, array $data): LogisticsErrand
    {
        $statusValue = $data['status'] ?? $errand->status->value;
        $status = ErrandStatus::tryFrom((string) $statusValue) ?? $errand->status;

        $hasRunnerKey = array_key_exists('errand_runner', $data);
        $assignedRunner = is_array($data['errand_runner'] ?? null) ? $data['errand_runner'] : null;
        $runnerRequests = is_array($data['runner_requests'] ?? null) ? $data['runner_requests'] : $errand->runner_requests;

        $paymentStatus = $errand->payment_status;
        if (isset($data['transaction']['status']) && $data['transaction']['status'] === 'successful') {
            $paymentStatus = 'paid';
        } elseif ($status === ErrandStatus::Confirmed && $paymentStatus === 'pending') {
            $paymentStatus = 'paid';
        }

        $updates = [
            'status' => $status,
            'payment_status' => $paymentStatus,
            'total_amount' => (float) ($data['total_amount'] ?? $errand->total_amount),
            'topup_amount' => (float) ($data['topup_amount'] ?? $errand->topup_amount),
            'completion_code' => $data['completion_code'] ?? $errand->completion_code,
            'assigned_runner_request_id' => $assignedRunner !== null
                ? (isset($assignedRunner['id']) ? (int) $assignedRunner['id'] : $errand->assigned_runner_request_id)
                : ($hasRunnerKey ? null : $errand->assigned_runner_request_id),
            'runner_details' => $assignedRunner !== null
                ? $assignedRunner
                : ($hasRunnerKey ? null : $errand->runner_details),
            'runner_requests' => $runnerRequests,
            'cancellation_reason' => $data['reason_for_cancellation'] ?? $errand->cancellation_reason,
            'confirmed_at' => $this->parseDate($data['confirmed_at'] ?? null) ?? $errand->confirmed_at,
            'assigned_at' => $this->parseDate($data['assigned_at'] ?? null) ?? $errand->assigned_at,
            'started_at' => $this->parseDate($data['started_at'] ?? null) ?? $errand->started_at,
            'completed_at' => $this->parseDate($data['completed_at'] ?? null) ?? $errand->completed_at,
            'canceled_at' => $this->parseDate($data['canceled_at'] ?? null) ?? $errand->canceled_at,
            'raw_payload' => $data,
        ];

        $errand->update($updates);
        $errand = $errand->fresh(['events', 'order', 'vendor']);

        $this->syncLinkedMarketplaceOrder($errand);

        return $errand;
    }

    /**
     * Synchronize linked marketplace order items when a Peearns errand progresses.
     */
    private function syncLinkedMarketplaceOrder(LogisticsErrand $errand): void
    {
        if ($errand->order_id === null || $errand->vendor_id === null || $errand->order === null || $errand->vendor === null) {
            return;
        }

        $targetOrderStatus = match ($errand->status) {
            ErrandStatus::Confirmed, ErrandStatus::Assigned => OrderStatus::Processing,
            ErrandStatus::Ongoing => OrderStatus::Shipped,
            ErrandStatus::Completed => OrderStatus::Delivered,
            default => null,
        };

        if ($targetOrderStatus === null) {
            return;
        }

        $items = $errand->order->items()
            ->where('vendor_id', $errand->vendor_id)
            ->get();

        foreach ($items as $item) {
            if ($item->fulfillment_status->canTransitionTo($targetOrderStatus)) {
                $this->vendorOrderService->updateFulfillmentStatus(
                    vendor: $errand->vendor,
                    order: $errand->order,
                    nextStatus: $targetOrderStatus,
                    payload: [
                        'carrier' => 'Peearns',
                        'tracking_number' => $errand->errand_id,
                    ],
                    specificItem: $item,
                );
            }
        }
    }

    /**
     * Record chat webhook events against a matching errand when channel metadata is available.
     *
     * @param  array<string, mixed>  $data
     */
    private function handleChatWebhook(string $event, ?string $externalEventId, Carbon $timestamp, array $data): ?LogisticsErrand
    {
        $channelId = $data['channel_id'] ?? null;
        if ($channelId === null) {
            return null;
        }

        $errand = LogisticsErrand::query()
            ->where('raw_payload->chat_channel_id', $channelId)
            ->orWhere('raw_payload->errand_details->chat_channel_id', $channelId)
            ->first();

        if ($errand === null) {
            return null;
        }

        LogisticsEvent::query()->create([
            'logistics_errand_id' => $errand->id,
            'event' => $event,
            'external_event_id' => $externalEventId,
            'payload' => $data,
            'occurred_at' => $timestamp,
        ]);

        return $errand;
    }

    /**
     * Parse Peearns timestamps safely.
     */
    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
