<?php

namespace App\Http\Controllers\Api;

use App\Billing\MerchantDashboard;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request, int $merchant, MerchantDashboard $dashboard): JsonResponse
    {
        $tenant = $this->merchant($request);

        // 404 rather than 403: do not reveal which merchant ids exist.
        abort_unless($tenant->id === $merchant, 404);

        return response()->json(['data' => $dashboard->for($tenant)]);
    }
}
