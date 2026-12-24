<?php

namespace App\Http\Controllers\Web;

use App\Billing\PlanCatalog;
use App\Enums\BillingInterval;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlanRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function __construct(private readonly PlanCatalog $plans) {}

    public function index(Request $request): View
    {
        $merchant = $this->merchant($request);

        return view('plans.index', [
            'merchant' => $merchant,
            'plans' => $merchant->plans()
                ->with('currentVersion')
                ->withCount('activeSubscriptions')
                ->orderByRaw('archived_at IS NOT NULL')
                ->orderBy('id')
                ->paginate(20),
        ]);
    }

    public function create(Request $request): View
    {
        return view('plans.create', ['merchant' => $this->merchant($request), 'intervals' => BillingInterval::cases()]);
    }

    public function store(PlanRequest $request): RedirectResponse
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

        return redirect()->route('plans.index')->with('status', "{$plan->name} was created.");
    }

    public function edit(Request $request, int $plan): View
    {
        $merchant = $this->merchant($request);

        return view('plans.edit', [
            'merchant' => $merchant,
            'plan' => $merchant->plans()->withCount('activeSubscriptions')
                ->with(['versions' => fn ($query) => $query->orderByDesc('version')])
                ->findOrFail($plan),
        ]);
    }

    public function update(PlanRequest $request, int $plan): RedirectResponse
    {
        $plan = $this->merchant($request)->plans()->findOrFail($plan);
        $this->plans->update($plan, $request->validated('name'), $request->prices());

        return redirect()->route('plans.edit', $plan)->with('status', 'Your changes were saved.');
    }

    public function destroy(Request $request, int $plan): RedirectResponse
    {
        $plan = $this->merchant($request)->plans()->findOrFail($plan);
        $this->plans->archive($plan);

        return redirect()->route('plans.index')->with('status', "{$plan->name} was archived.");
    }
}
