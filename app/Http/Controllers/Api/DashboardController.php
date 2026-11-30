<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** GET /api/dashboard - customers only get numbers for their own shipments */
    public function __invoke(Request $request, DashboardService $dashboard): JsonResponse
    {
        return response()->json(['data' => $dashboard->summary($request->user())]);
    }
}
