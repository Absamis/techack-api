<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\LogisticsErrandResource;
use App\Models\LogisticsErrand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class AdminLogisticsController extends Controller
{
    /**
     * List all Peearns logistics errands across the platform.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = LogisticsErrand::query()
            ->with(['vendor:id,store_name,slug', 'order:id,order_number,status'])
            ->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search): void {
                $q->where('errand_id', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        return LogisticsErrandResource::collection($query->paginate($perPage));
    }

    /**
     * Show detailed information and event log for a Peearns logistics errand.
     */
    public function show(LogisticsErrand $logisticsErrand): JsonResponse
    {
        $logisticsErrand->load(['events', 'vendor:id,store_name,slug', 'order:id,order_number,status']);

        return response()->json([
            'data' => new LogisticsErrandResource($logisticsErrand),
        ], Response::HTTP_OK);
    }
}
