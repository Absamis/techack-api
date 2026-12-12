<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistics\CreateLogisticsErrandRequest;
use App\Http\Requests\Logistics\GetLogisticsQuoteRequest;
use App\Http\Requests\Logistics\SendLogisticsChatRequest;
use App\Http\Requests\Logistics\TopupLogisticsErrandRequest;
use App\Http\Requests\Logistics\UpdateLogisticsRunnerRequest;
use App\Http\Requests\Logistics\UpdateLogisticsStatusRequest;
use App\Http\Resources\LogisticsErrandResource;
use App\Models\LogisticsErrand;
use App\Services\LogisticsErrandService;
use App\Services\PeearnsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class LogisticsController extends Controller
{
    public function __construct(
        public PeearnsService $peearnsService,
        public LogisticsErrandService $errandService,
    ) {}

    /**
     * List active Peearns institutions and pickup/drop-off locations.
     */
    public function locations(Request $request): JsonResponse
    {
        $type = $request->query('type');
        $userType = $request->query('user_type');
        $fresh = $request->boolean('fresh');

        $institutions = $this->peearnsService->getLocations(
            is_string($type) ? $type : null,
            is_string($userType) ? $userType : null,
            $fresh
        );

        return response()->json([
            'data' => $institutions,
        ], Response::HTTP_OK);
    }

    /**
     * Fetch a delivery quote between two Peearns location IDs.
     */
    public function quote(GetLogisticsQuoteRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $quote = $this->peearnsService->getQuote(
            fromLocationId: (int) $validated['from_location_id'],
            toLocationId: (int) $validated['to_location_id'],
            serviceAmount: isset($validated['service_amount']) ? (float) $validated['service_amount'] : null,
        );

        return response()->json([
            'data' => $quote,
        ], Response::HTTP_OK);
    }

    /**
     * List logistics errands initiated by or delivering to the authenticated user.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = LogisticsErrand::query()
            ->with(['vendor:id,store_name,slug', 'order:id,order_number,status,user_id'])
            ->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhereHas('order', fn ($orderQuery) => $orderQuery->where('user_id', $user->id));
            })
            ->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        return LogisticsErrandResource::collection($query->paginate($perPage));
    }

    /**
     * Book a standalone Peearns delivery errand directly as a customer/user.
     */
    public function store(CreateLogisticsErrandRequest $request): JsonResponse
    {
        $errand = $this->errandService->createStandaloneErrand(
            user: $request->user(),
            payload: $request->validated(),
        );

        return response()->json([
            'message' => 'Delivery errand created successfully.',
            'errand' => new LogisticsErrandResource($errand),
        ], Response::HTTP_CREATED);
    }

    /**
     * Show one logistics errand (optionally syncing live details from Peearns).
     */
    public function show(Request $request, LogisticsErrand $logisticsErrand): JsonResponse
    {
        if ($request->user()->cannot('view', $logisticsErrand)) {
            return $this->forbiddenResponse('You are not authorized to view this errand.');
        }

        if ($request->boolean('refresh')) {
            $logisticsErrand = $this->errandService->syncErrandFromPeearns($logisticsErrand);
        } else {
            $logisticsErrand->load(['events', 'order:id,order_number,status,user_id', 'vendor:id,store_name,slug']);
        }

        return response()->json([
            'data' => new LogisticsErrandResource($logisticsErrand),
        ], Response::HTTP_OK);
    }

    /**
     * Verify a Peearns payment transaction and synchronize the associated errand.
     */
    public function verifyPayment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:255'],
        ]);

        $errand = LogisticsErrand::query()
            ->where('payment_reference', $validated['reference'])
            ->orWhere('reference', $validated['reference'])
            ->firstOrFail();

        if ($request->user()->cannot('view', $errand)) {
            return $this->forbiddenResponse('You are not authorized to verify payment for this errand.');
        }

        $updated = $this->errandService->verifyPayment($validated['reference']);

        return response()->json([
            'message' => 'Payment verified.',
            'errand' => new LogisticsErrandResource($updated),
        ], Response::HTTP_OK);
    }

    /**
     * Update an errand's status on Peearns (ongoing or canceled).
     */
    public function updateStatus(UpdateLogisticsStatusRequest $request, LogisticsErrand $logisticsErrand): JsonResponse
    {
        if ($request->user()->cannot('manage', $logisticsErrand)) {
            return $this->forbiddenResponse('You are not authorized to update this errand.');
        }

        $validated = $request->validated();

        $updated = $this->errandService->updateStatus(
            errand: $logisticsErrand,
            status: $validated['status'],
            reason: $validated['cancellation_reason'] ?? null,
        );

        return response()->json([
            'message' => 'Errand status updated successfully.',
            'errand' => new LogisticsErrandResource($updated),
        ], Response::HTTP_OK);
    }

    /**
     * Assign or reject a runner request on a Peearns errand.
     */
    public function updateRunner(UpdateLogisticsRunnerRequest $request, LogisticsErrand $logisticsErrand): JsonResponse
    {
        if ($request->user()->cannot('manage', $logisticsErrand)) {
            return $this->forbiddenResponse('You are not authorized to manage runners for this errand.');
        }

        $validated = $request->validated();

        $updated = $this->errandService->updateRunner(
            errand: $logisticsErrand,
            requestId: (int) $validated['request_id'],
            status: $validated['status'],
        );

        return response()->json([
            'message' => 'Runner status updated successfully.',
            'errand' => new LogisticsErrandResource($updated),
        ], Response::HTTP_OK);
    }

    /**
     * Add additional funds to an active Peearns errand.
     */
    public function topup(TopupLogisticsErrandRequest $request, LogisticsErrand $logisticsErrand): JsonResponse
    {
        if ($request->user()->cannot('manage', $logisticsErrand)) {
            return $this->forbiddenResponse('You are not authorized to top up this errand.');
        }

        $validated = $request->validated();

        $result = $this->errandService->topup(
            errand: $logisticsErrand,
            amount: (float) $validated['amount'],
            callbackUrl: $validated['callback_url'] ?? null,
        );

        return response()->json([
            'message' => 'Errand top-up initiated.',
            'errand' => new LogisticsErrandResource($result['errand']),
            'payment_details' => $result['payment_details'],
        ], Response::HTTP_OK);
    }

    /**
     * Load conversation channel and messages with a runner on an errand.
     */
    public function loadConversations(Request $request, LogisticsErrand $logisticsErrand, int $runnerId): JsonResponse
    {
        if ($request->user()->cannot('manage', $logisticsErrand)) {
            return $this->forbiddenResponse('You are not authorized to access this conversation.');
        }

        if ($errorResponse = $this->ensureAssignedRunnerForChat($logisticsErrand, $runnerId)) {
            return $errorResponse;
        }

        $data = $this->peearnsService->loadConversations((string) $logisticsErrand->errand_id, $runnerId);

        return response()->json([
            'data' => $data,
        ], Response::HTTP_OK);
    }

    /**
     * Send a chat message or attachment to a runner on an errand.
     */
    public function sendChat(SendLogisticsChatRequest $request, LogisticsErrand $logisticsErrand, int $runnerId): JsonResponse
    {
        if ($request->user()->cannot('manage', $logisticsErrand)) {
            return $this->forbiddenResponse('You are not authorized to message on this errand.');
        }

        if ($errorResponse = $this->ensureAssignedRunnerForChat($logisticsErrand, $runnerId)) {
            return $errorResponse;
        }

        $validated = $request->validated();

        $data = $this->peearnsService->sendChat(
            errandId: (string) $logisticsErrand->errand_id,
            runnerId: $runnerId,
            message: $validated['message'] ?? null,
            attachment: $request->file('attachment'),
            repliedTo: isset($validated['replied_to']) ? (int) $validated['replied_to'] : null,
        );

        return response()->json([
            'message' => 'Message sent.',
            'data' => $data,
        ], Response::HTTP_OK);
    }

    /**
     * Delete a chat message from the conversation.
     */
    public function deleteChat(Request $request, LogisticsErrand $logisticsErrand, int $runnerId): JsonResponse
    {
        if ($request->user()->cannot('manage', $logisticsErrand)) {
            return $this->forbiddenResponse('You are not authorized to delete messages on this errand.');
        }

        if ($errorResponse = $this->ensureAssignedRunnerForChat($logisticsErrand, $runnerId)) {
            return $errorResponse;
        }

        $validated = $request->validate([
            'message_id' => ['required', 'integer', 'min:1'],
        ]);

        $this->peearnsService->deleteChat(
            errandId: (string) $logisticsErrand->errand_id,
            runnerId: $runnerId,
            messageId: (int) $validated['message_id'],
        );

        return response()->json([
            'message' => 'Chat message deleted.',
        ], Response::HTTP_OK);
    }

    /**
     * Fetch a base64 image attachment from a chat message.
     */
    public function imageAttachment(Request $request, LogisticsErrand $logisticsErrand, int $messageId): JsonResponse
    {
        if ($request->user()->cannot('manage', $logisticsErrand)) {
            return $this->forbiddenResponse('You are not authorized to view attachments for this errand.');
        }

        $dataUri = $this->peearnsService->getImageAttachment((string) $logisticsErrand->errand_id, $messageId);

        return response()->json([
            'data' => $dataUri,
        ], Response::HTTP_OK);
    }

    /**
     * Stream a chat file attachment download from Peearns.
     */
    public function downloadAttachment(Request $request, LogisticsErrand $logisticsErrand, int $messageId): Response
    {
        if ($request->user()->cannot('manage', $logisticsErrand)) {
            return $this->forbiddenResponse('You are not authorized to download attachments for this errand.');
        }

        $upstream = $this->peearnsService->downloadAttachment((string) $logisticsErrand->errand_id, $messageId);

        return response($upstream->body(), Response::HTTP_OK, [
            'Content-Type' => $upstream->header('Content-Type') ?: 'application/octet-stream',
            'Content-Disposition' => $upstream->header('Content-Disposition') ?: 'attachment',
        ]);
    }

    /**
     * Build a consistent 403 forbidden response.
     */
    protected function forbiddenResponse(string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
        ], Response::HTTP_FORBIDDEN);
    }

    /**
     * Enforce Peearns chat rule: conversations are only allowed with the assigned errand_runner.
     */
    protected function ensureAssignedRunnerForChat(LogisticsErrand $errand, int $runnerId): ?JsonResponse
    {
        if (! is_array($errand->runner_details)) {
            return response()->json([
                'message' => 'You can only chat after assigning a runner to this errand.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $assignedId = $errand->runner_details['id'] ?? $errand->assigned_runner_request_id;
        if ($assignedId !== null && (int) $assignedId !== $runnerId) {
            return response()->json([
                'message' => 'You can only chat with the assigned runner for this errand.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return null;
    }
}
