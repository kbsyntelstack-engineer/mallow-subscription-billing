<?php

namespace App\Http\Controllers\Api;

use App\Billing\SubscriptionManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubscriptionRequest;
use App\Http\Resources\SubscriptionResource;
use App\Models\Customer;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A customer has at most one active subscription, so it is addressed through the customer. */
class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionManager $subscriptions) {}

    public function store(SubscriptionRequest $request, int $customer): JsonResponse
    {
        $subscription = $this->subscriptions->subscribe(
            $this->customer($request, $customer),
            $this->merchant($request)->plans()->findOrFail($request->integer('plan_id')),
        );

        return $this->resource($subscription)->response()->setStatusCode(201);
    }

    public function update(SubscriptionRequest $request, int $customer): SubscriptionResource
    {
        return $this->resource($this->subscriptions->changePlan(
            $this->active($request, $customer),
            $this->merchant($request)->plans()->findOrFail($request->integer('plan_id')),
        ));
    }

    public function destroy(Request $request, int $customer): SubscriptionResource
    {
        return $this->resource($this->subscriptions->cancel($this->active($request, $customer)));
    }

    private function customer(Request $request, int $id): Customer
    {
        return $this->merchant($request)->customers()->findOrFail($id);
    }

    private function active(Request $request, int $customerId): Subscription
    {
        return $this->customer($request, $customerId)->activeSubscription()->firstOrFail();
    }

    private function resource(Subscription $subscription): SubscriptionResource
    {
        return new SubscriptionResource($subscription->load('latestCycle.segments.planVersion'));
    }
}
