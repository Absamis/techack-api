<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LogisticsErrandService;
use App\Services\PeearnsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PeearnsWebhookController extends Controller
{
    public function __construct(
        public PeearnsService $peearnsService,
        public LogisticsErrandService $errandService,
    ) {}

    /**
     * Handle incoming signed Peearns webhook events.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Signature');

        if (! $this->peearnsService->verifyWebhookSignature($rawBody, $signature)) {
            return response()->json([
                'message' => 'Invalid webhook signature.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $decoded = json_decode($rawBody, true);
        if (! is_array($decoded) || empty($decoded['event'])) {
            return response()->json([
                'message' => 'Malformed webhook payload.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $this->errandService->handleWebhook((string) $decoded['event'], $decoded);

        return response()->json([
            'received' => true,
        ], Response::HTTP_OK);
    }
}
