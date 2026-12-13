@php
    $endpoint = url('/api/collect/server-error');
    $laravelSnippet = <<<PHP
// bootstrap/app.php
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Support\Facades\Http;

->withExceptions(function (Exceptions \$exceptions) {
    \$exceptions->report(function (Throwable \$e) {
        if (! env('ANALYTICS_SERVER_KEY')) {
            return;
        }

        try {
            \$request = app()->runningInConsole() ? null : request();

            Http::timeout(2)->connectTimeout(1)
                ->withToken(env('ANALYTICS_SERVER_KEY'))
                ->post('{$endpoint}', [
                    'type' => get_class(\$e),
                    'message' => \$e->getMessage(),
                    'file' => \$e->getFile(),
                    'line' => \$e->getLine(),
                    'stack' => \$e->getTraceAsString(),
                    'url' => \$request?->url(),
                    'method' => \$request?->method(),
                    'ip' => \$request?->ip(),
                    'user_agent' => \$request?->userAgent(),
                    'release' => env('APP_VERSION'),
                    'environment' => app()->environment(),
                ]);
        } catch (Throwable) {
            // Never let error reporting break the app.
        }
    });
})
PHP;
    $curlSnippet = <<<SH
curl -X POST {$endpoint} \\
  -H "Authorization: Bearer \$ANALYTICS_SERVER_KEY" \\
  -H "Content-Type: application/json" -H "Accept: application/json" \\
  -d '{"type":"RuntimeException","message":"Something broke","file":"app/Orders.php","line":42,"stack":"...","url":"https://{$site->domain}/checkout","method":"POST"}'
SH;
@endphp

<x-form-section id="server-errors" title="Server errors" description="See the exact exception behind a 500 (message, file, line and stack trace), reported by your site's backend." class="scroll-mt-20">
    <div class="space-y-5">
        <p class="text-sm text-ink-2">
            A 500 is created on your server, so the browser and the uptime check only ever see “HTTP 500”. Have your app’s exception handler send each exception here with this site’s key. Exceptions show up under <a href="{{ route('sites.errors', $site) }}" class="font-medium text-accent hover:underline">Errors</a> with a <span class="chip !py-0 text-xs">Server</span> badge, and new issues go to your Slack, Discord and webhook channels.
        </p>

        @if (! $site->error_tracking_enabled)
            <p class="rounded-lg border border-warning/30 bg-warning-soft px-3.5 py-2.5 text-sm text-ink">Error tracking is off for this site, so server errors are accepted but not stored. Turn it on under Monitoring.</p>
        @endif

        @if ($site->server_key)
            <div x-data="{ shown: false, copied: false, key: {{ \Illuminate\Support\Js::from($site->server_key) }} }">
                <x-input-label value="Server key" />
                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                    <code class="input flex-1 truncate font-mono text-sm" x-text="shown ? key : key.slice(0, 10) + '•'.repeat(24)"></code>
                    <x-secondary-button type="button" @click="shown = !shown"><i class="bx text-lg" :class="shown ? 'bx-hide' : 'bx-show'"></i><span x-text="shown ? 'Hide' : 'Show'">Show</span></x-secondary-button>
                    <x-secondary-button type="button" @click="navigator.clipboard.writeText(key); copied = true; setTimeout(() => copied = false, 1600)"><i class="bx text-lg" :class="copied ? 'bx-check' : 'bx-copy'"></i><span x-text="copied ? 'Copied' : 'Copy'">Copy</span></x-secondary-button>
                </div>
                <p class="field-help">Keep it on the server, e.g. as <code class="inline-code">ANALYTICS_SERVER_KEY</code> in your <code class="inline-code">.env</code>. Never put it in front-end code.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('sites.server-key.store', $site) }}" onsubmit="return confirm('Create a new key? The current key stops working immediately.')">
                    @csrf
                    <x-secondary-button type="submit"><i class="bx bx-refresh text-lg"></i> Rotate key</x-secondary-button>
                </form>
                <form method="POST" action="{{ route('sites.server-key.destroy', $site) }}" onsubmit="return confirm('Revoke the key? Server errors will no longer be accepted for this site.')">
                    @csrf
                    @method('DELETE')
                    <x-secondary-button type="submit" class="!text-danger"><i class="bx bx-block text-lg"></i> Revoke</x-secondary-button>
                </form>
            </div>

            <details class="group rounded-lg border border-line bg-canvas/40" open>
                <summary class="cursor-pointer select-none px-3.5 py-2.5 text-sm font-medium text-ink">Laravel setup</summary>
                <div class="space-y-3 border-t border-line px-3.5 py-3 text-sm text-ink-2">
                    <p>Add <code class="inline-code">ANALYTICS_SERVER_KEY</code> to the app’s <code class="inline-code">.env</code>, then add this to <code class="inline-code">bootstrap/app.php</code>. Laravel still logs the exception as usual; this only sends a copy. 404s and validation errors aren’t reported, because Laravel doesn’t report them.</p>
                    <div x-data="{ copied: false, snippet: {{ \Illuminate\Support\Js::from($laravelSnippet) }} }" class="relative">
                        <pre class="code-block max-h-96 pe-24 text-[12px] leading-5"><code x-text="snippet"></code></pre>
                        <button type="button" @click="navigator.clipboard.writeText(snippet); copied = true; setTimeout(() => copied = false, 1600)" class="absolute end-2 top-2 inline-flex h-7 items-center gap-1.5 rounded-md bg-white/10 px-2.5 text-xs font-medium text-white transition hover:bg-white/20">
                            <i class="bx text-sm" :class="copied ? 'bx-check' : 'bx-copy'"></i>
                            <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                        </button>
                    </div>
                </div>
            </details>

            <details class="group rounded-lg border border-line bg-canvas/40">
                <summary class="cursor-pointer select-none px-3.5 py-2.5 text-sm font-medium text-ink">Any other backend (HTTP API)</summary>
                <div class="space-y-3 border-t border-line px-3.5 py-3 text-sm text-ink-2">
                    <p><code class="inline-code">POST {{ $endpoint }}</code> with the key as a Bearer token and a JSON body. Only <code class="inline-code">type</code> and <code class="inline-code">message</code> matter for grouping; everything else is optional. Send <code class="inline-code">ip</code> and <code class="inline-code">user_agent</code> of the visitor to count affected users (the IP is only used for a daily, salted hash).</p>
                    <pre class="code-block text-[12px] leading-5"><code>{{ $curlSnippet }}</code></pre>
                </div>
            </details>
        @else
            <form method="POST" action="{{ route('sites.server-key.store', $site) }}">
                @csrf
                <x-secondary-button type="submit"><i class="bx bx-key text-lg"></i> Create server key</x-secondary-button>
            </form>
        @endif
    </div>
</x-form-section>
