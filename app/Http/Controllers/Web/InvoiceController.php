<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $merchant = $this->merchant($request);

        return view('invoices.index', [
            'merchant' => $merchant,
            'invoices' => $merchant->invoices()->with('customer')->orderByDesc('id')->simplePaginate(20),
        ]);
    }

    public function show(Request $request, int $invoice): View
    {
        $merchant = $this->merchant($request);

        return view('invoices.show', [
            'merchant' => $merchant,
            'invoice' => $merchant->invoices()->with(['customer', 'lines'])->findOrFail($invoice),
        ]);
    }
}
