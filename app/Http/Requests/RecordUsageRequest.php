<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class RecordUsageRequest extends FormRequest
{
    /** ISO 8601, with "Z" (p) or a numeric offset (P), and optional fractions. */
    private const array TIME_FORMATS = [
        'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:sp', 'Y-m-d\TH:i:s.vP', 'Y-m-d\TH:i:s.vp', 'Y-m-d\TH:i:s.uP', 'Y-m-d\TH:i:s.up',
    ];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:64', 'regex:/\A[A-Za-z0-9._:\-]+\z/'],
            'customer_id' => ['required', 'integer', 'min:1'],
            'units' => ['required', 'integer', 'min:1', 'max:'.config('billing.usage.max_units_per_event')],
            // An explicit offset is required: a bare local time would be ambiguous.
            'occurred_at' => ['sometimes', 'date_format:'.implode(',', self::TIME_FORMATS)],
        ];
    }

    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'The Idempotency-Key header is required.',
            'idempotency_key.max' => 'The Idempotency-Key header may not be longer than 64 characters.',
            'idempotency_key.regex' => 'The Idempotency-Key header may only contain letters, digits and . _ : -',
            'occurred_at.date_format' => 'The occurred_at field must be ISO 8601 with a UTC offset, e.g. 2026-01-31T10:15:00Z.',
        ];
    }

    public function occurredAt(): ?CarbonImmutable
    {
        return $this->has('occurred_at') ? CarbonImmutable::parse($this->validated('occurred_at')) : null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }
}
