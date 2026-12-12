<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistics\CreateLogisticsErrandRequest;
use App\Http\Requests\Logistics\DispatchOrderPeearnsRequest;
use App\Http\Resources\LogisticsErrandResource;
use App\Models\LogisticsErrand;
use App\Models\Order;
use App\Services\LogisticsErrandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class VendorLogisticsController extends Controller
{
    public function __construct(public LogisticsErrandService $errandService) {}

    /**
     * List Peearns errands belonging to the authenticated vendor (standalone and order-linked).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $vendor = $request->user()->vendor;

        $query = LogisticsErrand::query()
            ->with(['order:id,order_number,status', 'vendor:id,store_name,slug'])
            ->where('vendor_id', $vendor->id)
            ->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        return LogisticsErrandResource::collection($query->paginate($perPage));
    }

    /**
     * Book a standalone Peearns delivery errand on behalf of the vendor store.
     */
    public function store(CreateLogisticsErrandRequest $request): JsonResponse
    {
        $user = $request->user();

        $errand = $this->errandService->createStandaloneErrand(
            user: $user,
            payload: $request->validated(),
            vendor: $user->vendor,
        );

        return response()->json([
            'message' => 'Vendor logistics errand created successfully.',
            'errand' => new LogisticsErrandResource($errand),
        ], Response::HTTP_CREATED);
    }

    /**
     * Dispatch a marketplace order through Peearns for the authenticated vendor.
     */
    public function dispatchOrder(DispatchOrderPeearnsRequest $request, Order $order): JsonResponse
    {
        if ($request->user()->cannot('manageForVendor', $order)) {
            return response()->json([
                'message' => 'You are not authorized to dispatch this order.',
            ], Response::HTTP_FORBIDDEN);
        }

        $errand = $this->errandService->dispatchOrderViaPeearns(
            vendor: $request->user()->vendor,
            order: $order,
            payload: $request->validated(),
        );

        return response()->json([
            'message' => 'Order dispatched via Peearns successfully.',
            'errand' => new LogisticsErrandResource($errand),
        ], Response::HTTP_CREATED);
    }
}
