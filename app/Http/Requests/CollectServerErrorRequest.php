<?php

namespace App\Http\Requests;

use App\Services\Monitoring\Release;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A server-side exception reported by a monitored site's own backend
 * (e.g. from Laravel's exception handler), routed by its domain or, for
 * sites that require one, by its server key. Oversized fields are truncated rather than rejected, so a
 * long stack trace still gets recorded.
 */
class CollectServerErrorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'domain' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'max:500'],
            'message' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'string', 'max:4096'],
            'line' => ['nullable', 'integer', 'min:0'],
            'stack' => ['nullable', 'string', 'max:200000'],
            'url' => ['nullable', 'string', 'max:8192'],
            'method' => ['nullable', 'string', 'max:20'],
            'release' => ['nullable', 'string', 'max:255'],
            'environment' => ['nullable', 'string', 'max:255'],
            'ip' => ['nullable', 'ip'],
            'user_agent' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array{type: string, message: string, source: ?string, line: ?int, stack: ?string, release: ?string} */
    public function errorDetails(): array
    {
        $file = trim((string) $this->input('file'));
        $stack = trim((string) $this->input('stack'));

        return [
            'type' => mb_substr(trim((string) $this->input('type')) ?: 'Exception', 0, 120),
            // An empty message is common for server exceptions (e.g. a bare
            // `throw new RuntimeException`), so fall back to the class.
            'message' => mb_substr(trim((string) $this->input('message')), 0, 1000) ?: '(no message)',
            'source' => $file !== '' ? mb_substr($file, 0, 2048) : null,
            'line' => $this->filled('line') ? min($this->integer('line'), 4294967295) : null,
            'stack' => $stack !== '' ? mb_substr($stack, 0, 16000) : null,
            'release' => Release::normalize($this->input('release')),
        ];
    }

    /** @return array{hostname: ?string, pathname: string, method: ?string} Query strings are dropped. */
    public function requestDetails(): array
    {
        $url = trim((string) $this->input('url'));
        $parts = $url !== '' ? (parse_url($url) ?: []) : [];
        $method = strtoupper(trim((string) $this->input('method')));

        return [
            'hostname' => isset($parts['host']) ? mb_substr(strtolower($parts['host']), 0, 255) : null,
            'pathname' => mb_substr($parts['path'] ?? '/', 0, 2048) ?: '/',
            'method' => preg_match('/^[A-Z]{3,10}$/', $method) ? $method : null,
        ];
    }

    public function environment(): ?string
    {
        $environment = trim((string) $this->input('environment'));

        return $environment !== '' ? mb_substr($environment, 0, 64) : null;
    }
}
