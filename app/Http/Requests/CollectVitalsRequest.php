<?php

namespace App\Http\Requests;

use App\Models\WebVital;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Page speed measurements for one page load, sent by tracker.js when the
 * page is hidden: {"metrics": {"LCP": 1840, "CLS": 0.02, "INP": 96, ...}}.
 */
class CollectVitalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'domain' => ['required', 'string', 'max:255'],
            'hostname' => ['nullable', 'string', 'max:255'],
            'pathname' => ['required', 'string', 'max:2048'],
            'release' => ['nullable', 'string', 'max:255'],
            'metrics' => ['required', 'array'],
        ];
    }

    /**
     * Known metrics with a plausible numeric value; anything else is
     * dropped rather than failing the whole request.
     *
     * @return array<string, float>
     */
    public function metrics(): array
    {
        $metrics = [];

        foreach ((array) $this->input('metrics') as $name => $value) {
            if (! isset(WebVital::METRICS[$name]) || ! is_numeric($value)) {
                continue;
            }

            $value = (float) $value;

            if ($value >= 0 && $value <= WebVital::MAX_VALUES[$name]) {
                $metrics[$name] = $value;
            }
        }

        return $metrics;
    }
}
