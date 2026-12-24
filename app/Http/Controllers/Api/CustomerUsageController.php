<?php

namespace App\Http\Controllers\Api;

use App\Billing\CustomerUsage;
use App\Http\Controllers\Controller;
use App\Http\Resources\SegmentUsageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerUsageController extends Controller
{
    /** The usage of the current billing cycle, up to this moment. */
    public function show(Request $request, int $customer, CustomerUsage $usage): JsonResponse
    {
        $merchant = $this->merchant($request);
        $cycle = $merchant->customers()->findOrFail($customer)
            ->activeSubscription()->firstOrFail()
            ->latestCycle()->with('segments')->firstOrFail();

        return response()->json(['data' => [
            'currency' => $merchant->currency,
            'period' => ['from' => $cycle->service_start->toDateString(), 'until' => $cycle->service_end->toDateString()],
            'segments' => SegmentUsageResource::collection($usage->of($cycle)),
        ]]);
    }
}
