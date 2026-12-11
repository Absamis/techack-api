<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\VendorDashboardRequest;
use App\Services\VendorDashboardService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class VendorDashboardController extends Controller
{
    public function __construct(public VendorDashboardService $dashboardService) {}

    /**
     * Return dashboard overview metrics, charts, and alerts for the authenticated vendor.
     */
    public function overview(VendorDashboardRequest $request): JsonResponse
    {
        $vendor = $request->user()->vendor;

        return response()->json([
            'data' => $this->dashboardService->getOverview($vendor, $request->validated()),
        ], Response::HTTP_OK);
    }
}
