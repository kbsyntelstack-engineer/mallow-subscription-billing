<?php

namespace App\Http\Controllers\Web;

use App\Billing\SubscriptionManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubscriptionRequest;
use App\Models\Customer;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionManager $subscriptions) {}

    public function store(SubscriptionRequest $request, int $customer): RedirectResponse
    {
        $plan = $this->plan($request);
        $this->subscriptions->subscribe($this->customer($request, $customer), $plan);

        return back()->with('status', "The subscription to {$plan->name} has started.");
    }

    public function update(SubscriptionRequest $request, int $customer): RedirectResponse
    {
        $plan = $this->plan($request);
        $this->subscriptions->changePlan($this->customer($request, $customer)->activeSubscription()->firstOrFail(), $plan);

        return back()->with('status', "The plan was changed to {$plan->name}, starting today.");
    }

    public function destroy(Request $request, int $customer): RedirectResponse
    {
        $this->subscriptions->cancel($this->customer($request, $customer)->activeSubscription()->firstOrFail());

        return back()->with('status', 'The subscription was cancelled. It ends at the end of today.');
    }

    private function customer(Request $request, int $id): Customer
    {
        return $this->merchant($request)->customers()->findOrFail($id);
    }

    private function plan(Request $request): Plan
    {
        return $this->merchant($request)->plans()->findOrFail($request->integer('plan_id'));
    }
}
