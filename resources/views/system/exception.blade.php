<x-app-layout>
    <x-slot name="title">{{ class_basename($exception->class) }} · System</x-slot>

    <x-page>
        <x-flash />

        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <a href="{{ route('system') }}" class="inline-flex items-center gap-1 text-sm text-ink-3 hover:text-ink">
                    <i class="bx bx-left-arrow-alt text-base"></i> System
                </a>
                <h1 class="mt-2 break-all text-xl font-semibold tracking-tight text-danger sm:text-2xl">{{ $exception->class }}</h1>
                <p class="mt-1 break-words text-[15px] text-ink">{{ $exception->message }}</p>
                <p class="mt-1 break-all font-mono text-xs text-ink-3">{{ $exception->file }}:{{ $exception->line }}</p>
            </div>
            <form method="POST" action="{{ route('system.exceptions.update', $exception) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ $exception->status === 'resolved' ? 'unresolved' : 'resolved' }}">
                <x-button type="submit" :variant="$exception->status === 'resolved' ? 'secondary' : 'primary'" :icon="$exception->status === 'resolved' ? 'bx-revision' : 'bx-check'">
                    {{ $exception->status === 'resolved' ? 'Reopen' : 'Resolve' }}
                </x-button>
            </form>
        </div>

        <section class="card overflow-hidden">
            <div class="grid grid-cols-2 gap-px bg-line md:grid-cols-4">
                <x-stat class="bg-surface px-5 py-4" label="Occurrences" :value="number_format($exception->occurrences)" icon="bx-error" />
                <x-stat class="bg-surface px-5 py-4" label="First seen" :value="$exception->first_seen_at->diffForHumans(short: true)" icon="bx-time-five" :hint="$exception->first_seen_at->toDayDateTimeString()" />
                <x-stat class="bg-surface px-5 py-4" label="Last seen" :value="$exception->last_seen_at->diffForHumans(short: true)" icon="bx-history" :hint="$exception->last_seen_at->toDayDateTimeString()" />
                <x-stat class="bg-surface px-5 py-4" label="Last user" :value="$exception->lastUser?->name ?? 'Guest'" icon="bx-user" :hint="$exception->lastUser?->email" />
            </div>
        </section>

        <x-card title="Last request" icon="bx-transfer">
            <p class="break-all font-mono text-sm text-ink"><span class="chip me-2 !font-mono">{{ $exception->last_method }}</span>{{ $exception->last_url }}</p>
        </x-card>

        <x-card title="Stack trace" icon="bx-code-block" description="From the most recent occurrence">
            <pre class="code-block max-h-[36rem] whitespace-pre text-[12px] leading-5">{{ $exception->trace }}</pre>
        </x-card>
    </x-page>
</x-app-layout>
