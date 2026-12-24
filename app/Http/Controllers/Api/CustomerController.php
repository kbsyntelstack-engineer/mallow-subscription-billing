<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Resources\CustomerResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return CustomerResource::collection(
            $this->merchant($request)->customers()->with('activeSubscription')->orderBy('id')->cursorPaginate(50),
        );
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = $this->merchant($request)->customers()->create($request->validated());

        return (new CustomerResource($customer))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $customer): CustomerResource
    {
        return new CustomerResource(
            $this->merchant($request)->customers()
                ->with('activeSubscription.latestCycle.segments.planVersion')
                ->findOrFail($customer),
        );
    }
}
