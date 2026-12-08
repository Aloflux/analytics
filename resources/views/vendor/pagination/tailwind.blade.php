@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex items-center justify-between gap-3">
        <p class="hidden text-sm text-ink-3 sm:block">
            @if ($paginator->firstItem())
                <span class="font-medium tabular-nums text-ink-2">{{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }}</span>
                of
                <span class="font-medium tabular-nums text-ink-2">{{ number_format($paginator->total()) }}</span>
            @else
                {{ $paginator->count() }} results
            @endif
        </p>

        <div class="flex flex-1 items-center justify-between gap-1 sm:flex-none sm:justify-end">
            @if ($paginator->onFirstPage())
                <span class="btn btn-secondary btn-sm pointer-events-none opacity-50" aria-disabled="true"><i class="bx bx-chevron-left"></i> {{ __('Previous') }}</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn btn-secondary btn-sm"><i class="bx bx-chevron-left"></i> {{ __('Previous') }}</a>
            @endif

            <div class="hidden items-center gap-1 md:flex">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="px-1.5 text-sm text-ink-3" aria-disabled="true">{{ $element }}</span>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="btn btn-sm btn-icon bg-subtle font-semibold text-ink">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="btn btn-ghost btn-sm btn-icon tabular-nums" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn btn-secondary btn-sm">{{ __('Next') }} <i class="bx bx-chevron-right"></i></a>
            @else
                <span class="btn btn-secondary btn-sm pointer-events-none opacity-50" aria-disabled="true">{{ __('Next') }} <i class="bx bx-chevron-right"></i></span>
            @endif
        </div>
    </nav>
@endif
