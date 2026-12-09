@if ($viewAsAdmin = request()->attributes->get('view_as_admin'))
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-warning/30 bg-warning-soft px-4 py-2 text-sm text-ink sm:px-6" role="status">
        <i class="bx bx-show text-lg text-warning"></i>
        <p class="min-w-0 flex-1">
            Viewing as <span class="font-semibold">{{ Auth::user()->name }}</span>
            <span class="text-ink-2">({{ Auth::user()->email }})</span>
            <span class="text-ink-3">· read-only, ends on its own after {{ \App\Http\Middleware\ViewAsUser::LIFETIME }} minutes</span>
        </p>
        <form method="POST" action="{{ route('view-as.stop') }}">
            @csrf
            <button type="submit" class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-ink px-3 text-xs font-semibold text-canvas transition hover:opacity-90">
                <i class="bx bx-log-out text-base"></i>
                Back to admin
            </button>
        </form>
    </div>
@endif
