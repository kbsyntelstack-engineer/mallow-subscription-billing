<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InvoiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['customer_id' => ['sometimes', 'integer']]);

        return InvoiceResource::collection(
            $this->merchant($request)->invoices()
                ->when($filters['customer_id'] ?? null, fn ($query, $id) => $query->where('customer_id', $id))
                ->orderByDesc('id')
                ->cursorPaginate(50),
        );
    }

    public function show(Request $request, int $invoice): InvoiceResource
    {
        return new InvoiceResource($this->merchant($request)->invoices()->with('lines')->findOrFail($invoice));
    }
}
