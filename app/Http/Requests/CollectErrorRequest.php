<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A JavaScript error reported by tracker.js (window "error",
 * "unhandledrejection", or analytics.captureError()). Oversized fields are
 * accepted and truncated rather than rejected, so a huge stack trace still
 * gets recorded.
 */
class CollectErrorRequest extends FormRequest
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
            'type' => ['nullable', 'string', 'max:500'],
            'message' => ['required', 'string', 'max:10000'],
            'source' => ['nullable', 'string', 'max:4096'],
            'line' => ['nullable', 'integer', 'min:0'],
            'column' => ['nullable', 'integer', 'min:0'],
            'stack' => ['nullable', 'string', 'max:50000'],
            'handled' => ['nullable', 'boolean'],
        ];
    }

    /** @return array{type: string, message: string, source: ?string, line: ?int, column: ?int, stack: ?string, handled: bool} */
    public function errorDetails(): array
    {
        $type = trim((string) $this->input('type')) ?: 'Error';
        $source = trim((string) $this->input('source'));
        $stack = trim((string) $this->input('stack'));

        return [
            'type' => mb_substr($type, 0, 120),
            'message' => mb_substr(trim((string) $this->input('message')), 0, 1000) ?: 'Unknown error',
            'source' => $source !== '' ? mb_substr($source, 0, 2048) : null,
            'line' => $this->filled('line') ? min($this->integer('line'), 4294967295) : null,
            'column' => $this->filled('column') ? min($this->integer('column'), 4294967295) : null,
            'stack' => $stack !== '' ? mb_substr($stack, 0, 8000) : null,
            'handled' => $this->boolean('handled'),
        ];
    }
}
