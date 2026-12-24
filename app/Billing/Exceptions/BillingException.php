<?php

namespace App\Billing\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A business rule was violated by the request. The API answers with JSON and a
 * stable machine-readable code, a web page shows the message. Not reported,
 * because it is not a fault of the system.
 */
class BillingException extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return back()->withInput()->withErrors(['billing' => $this->getMessage()]);
        }

        return response()->json(['message' => $this->getMessage(), 'code' => $this->errorCode], $this->status);
    }
}
