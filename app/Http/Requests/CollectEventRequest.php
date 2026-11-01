<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CollectEventRequest extends FormRequest
{
    private const MAX_PROPS = 10;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'domain' => ['required', 'string', 'max:255'],
            'hostname' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:120', 'regex:/\S/'],
            'pathname' => ['required', 'string', 'max:2048'],
            'props' => ['nullable', 'array', 'max:'.self::MAX_PROPS],
        ];
    }

    /**
     * Event properties reduced to flat string => string pairs (keys up to
     * 40 chars, values up to 255). Nested values are dropped.
     *
     * @return array<string, string>|null
     */
    public function props(): ?array
    {
        $props = [];

        foreach ((array) $this->input('props', []) as $key => $value) {
            if (! is_string($key) || trim($key) === '' || ! (is_scalar($value) || $value === null)) {
                continue;
            }

            $value = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
            $props[mb_substr(trim($key), 0, 40)] = mb_substr($value, 0, 255);

            if (count($props) >= self::MAX_PROPS) {
                break;
            }
        }

        return $props === [] ? null : $props;
    }
}
