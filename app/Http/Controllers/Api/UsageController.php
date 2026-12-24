<?php

namespace App\Http\Controllers\Api;

use App\Billing\UsageRecorder;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordUsageRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class UsageController extends Controller
{
    /** 201 for a new event, 200 with Idempotent-Replayed for a repeated one. */
    public function store(RecordUsageRequest $request, UsageRecorder $recorder): JsonResponse
    {
        $recorded = $recorder->record(
            $this->merchant($request),
            $request->integer('customer_id'),
            $request->validated('idempotency_key'),
            $request->integer('units'),
            $request->occurredAt(),
        );

        return response()->json(
            ['data' => [
                ...$recorded->event,
                'occurred_at' => CarbonImmutable::parse($recorded->event['occurred_at'], 'UTC')->toIso8601String(),
            ]],
            $recorded->replayed ? 200 : 201,
            $recorded->replayed ? ['Idempotent-Replayed' => 'true'] : [],
        );
    }
}
