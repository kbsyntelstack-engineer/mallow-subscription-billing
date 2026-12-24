<?php

namespace App\Http\Controllers\Web;

use App\Billing\CustomerUsage;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCustomerRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $merchant = $this->merchant($request);
        $search = trim((string) $request->string('search'));

        return view('customers.index', [
            'merchant' => $merchant,
            'search' => $search,
            'customers' => $merchant->customers()
                ->with('activeSubscription.plan')
                ->when($search !== '', fn ($query) => $query->whereAny(['name', 'email', 'external_id'], 'like', "%{$search}%"))
                ->orderByDesc('id')
                ->simplePaginate(20)
                ->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('customers.create', ['merchant' => $this->merchant($request)]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $customer = $this->merchant($request)->customers()->create($request->validated());

        return redirect()->route('customers.show', $customer)->with('status', "{$customer->name} was added. Choose a plan to start the subscription.");
    }

    public function show(Request $request, int $customer, CustomerUsage $usage): View
    {
        $merchant = $this->merchant($request);
        $customer = $merchant->customers()
            ->with(['activeSubscription.plan', 'activeSubscription.latestCycle.segments'])
            ->findOrFail($customer);
        $subscription = $customer->activeSubscription;

        return view('customers.show', [
            'merchant' => $merchant,
            'customer' => $customer,
            'subscription' => $subscription,
            'cycle' => $subscription?->latestCycle,
            'segments' => $subscription ? $usage->of($subscription->latestCycle) : [],
            'plans' => $merchant->plans()->with('currentVersion')->whereNull('archived_at')
                ->when($subscription, fn ($query) => $query->whereKeyNot($subscription->plan_id))
                ->orderBy('id')->get(),
            'invoices' => $merchant->invoices()->where('customer_id', $customer->id)->orderByDesc('id')->limit(12)->get(),
        ]);
    }
}
