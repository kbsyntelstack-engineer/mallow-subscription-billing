<?php

namespace App\Http\Controllers\Web;

use App\Billing\MerchantDashboard;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, MerchantDashboard $dashboard): View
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
}
