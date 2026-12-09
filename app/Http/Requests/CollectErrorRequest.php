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
            'release' => ['nullable', 'string', 'max:255'],
            'breadcrumbs' => ['nullable', 'array'],
        ];
    }

    /** @return array{type: string, message: string, source: ?string, line: ?int, column: ?int, stack: ?string, handled: bool, release: ?string, breadcrumbs: ?array} */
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
            'release' => \App\Services\Monitoring\Release::normalize($this->input('release')),
            'breadcrumbs' => $this->breadcrumbs(),
        ];
    }

    public const BREADCRUMB_CATEGORIES = ['click', 'navigation', 'fetch', 'xhr', 'console', 'error'];

    /**
     * The last (at most 30) breadcrumbs, oldest first. Anything malformed
     * is skipped rather than rejecting the error, URLs lose their query
     * strings again in case an old snippet sent them, and text is capped.
     *
     * @return list<array{t: int, c: string, m: string, l: string, ms?: int}>|null
     */
    private function breadcrumbs(): ?array
    {
        $crumbs = [];

        foreach (array_slice((array) $this->input('breadcrumbs', []), -30) as $crumb) {
            if (! is_array($crumb) || ! in_array($crumb['c'] ?? null, self::BREADCRUMB_CATEGORIES, true) || ! is_scalar($crumb['m'] ?? null)) {
                continue;
            }

            $message = mb_substr(trim((string) $crumb['m']), 0, 300);

            if (in_array($crumb['c'], ['fetch', 'xhr', 'navigation'], true)) {
                $message = preg_replace('#\?[^\s]*#', '', $message);
            }

            $item = [
                't' => is_numeric($crumb['t'] ?? null) ? (int) $crumb['t'] : 0,
                'c' => $crumb['c'],
                'm' => $message,
                'l' => in_array($crumb['l'] ?? null, ['info', 'warning', 'error'], true) ? $crumb['l'] : 'info',
            ];

            if (is_numeric($crumb['d']['ms'] ?? null)) {
                $item['ms'] = max(0, min((int) $crumb['d']['ms'], 3_600_000));
            }

            $crumbs[] = $item;
        }

        return $crumbs === [] ? null : $crumbs;
    }
}
