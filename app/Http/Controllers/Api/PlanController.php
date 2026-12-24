<?php

namespace App\Http\Controllers\Api;

use App\Billing\PlanCatalog;
use App\Enums\BillingInterval;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlanRequest;
use App\Http\Resources\PlanResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PlanController extends Controller
{
    public function __construct(private readonly PlanCatalog $plans) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return PlanResource::collection($this->merchant($request)->plans()->orderBy('id')->paginate(50));
    }

    public function store(PlanRequest $request): JsonResponse
    {
        $prices = $request->prices();

        $plan = $this->plans->create(
            $this->merchant($request),
            $request->validated('name'),
            $request->enum('billing_interval', BillingInterval::class),
            $prices['base_price_minor'],
            $prices['included_units'],
            $prices['overage_rate_micros'],
        );

        return (new PlanResource($plan))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $plan): PlanResource
    {
        return new PlanResource($this->merchant($request)->plans()->findOrFail($plan));
    }

    public function update(PlanRequest $request, int $plan): PlanResource
    {
        $plan = $this->merchant($request)->plans()->findOrFail($plan);

        return new PlanResource($this->plans->update($plan, $request->validated('name'), $request->prices()));
    }

    public function destroy(Request $request, int $plan): Response
    {
        $this->plans->archive($this->merchant($request)->plans()->findOrFail($plan));

        return response()->noContent();
    }
}
