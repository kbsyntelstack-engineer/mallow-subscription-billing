<?php

namespace App\Http\Requests;

use App\Enums\BillingInterval;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Creates a plan (POST) or changes some of its fields (PATCH). */
class PlanRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'name' => [
                $presence, 'string', 'max:100',
                Rule::unique('plans')
                    ->where('merchant_id', $this->attributes->get('merchant')->id)
                    ->ignore($this->route('plan')),
            ],
            // Fixed once created: subscribers' cycles depend on it.
            'billing_interval' => $creating ? ['required', Rule::enum(BillingInterval::class)] : ['prohibited'],
            // Decimal strings, because JSON floats cannot represent money exactly.
            'base_price' => [$presence, 'string', 'regex:/\A\d{1,10}(\.\d{1,2})?\z/'],
            'included_units' => [$presence, 'integer', 'min:0', 'max:1000000000000'],
            'overage_rate' => [$presence, 'string', 'regex:/\A\d{1,6}(\.\d{1,6})?\z/'],
        ];
    }

    public function messages(): array
    {
        return [
            'base_price.regex' => 'The base price must be a decimal string with at most 2 decimals, e.g. "4999.00".',
            'overage_rate.regex' => 'The overage rate must be a decimal string with at most 6 decimals, e.g. "0.05".',
        ];
    }

    /** @return array{base_price_minor?: int, included_units?: int, overage_rate_micros?: int} */
    public function prices(): array
    {
        $data = $this->validated();
        $prices = [];

        if (isset($data['base_price'])) {
            $prices['base_price_minor'] = Money::toMinor($data['base_price']);
        }

        if (isset($data['included_units'])) {
            $prices['included_units'] = (int) $data['included_units'];
        }

        if (isset($data['overage_rate'])) {
            $prices['overage_rate_micros'] = Money::toMicros($data['overage_rate']);
        }

        return $prices;
    }
}
