<?php

namespace App\Http\Controllers\Web;

use App\Billing\MerchantDashboard;
use App\Http\Controllers\Controller;
use App\Jobs\AggregateMerchantUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function show(Request $request, MerchantDashboard $dashboard): View
    {
        $merchant = $this->merchant($request);

        return view('dashboard', [
            'merchant' => $merchant,
            'dashboard' => $dashboard->for($merchant),
            'system' => [
                'cache' => config('cache.default'),
                'pricing_ttl_hours' => intdiv((int) config('billing.cache.plan_version_ttl'), 3600),
                'customers_per_job' => (int) config('billing.aggregation.customers_per_job'),
                'rate_limit' => $merchant->usage_rate_limit,
            ],
        ]);
    }

    /** Ask for up-to-date totals now instead of waiting for the next scheduled run. */
    public function refresh(Request $request): RedirectResponse
    {
        dispatch(AggregateMerchantUsage::forOpenDays($this->merchant($request)));

        return redirect()->route('dashboard')->with('refreshing', true);
    }
}
