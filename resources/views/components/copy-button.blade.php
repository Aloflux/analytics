{{--
    Copies `text` to the clipboard. Falls back to a hidden textarea where
    the Clipboard API isn't available (plain http, older browsers).
--}}
@props(['text', 'label' => 'Copy', 'copiedLabel' => 'Copied', 'variant' => 'secondary', 'size' => null, 'iconOnly' => false])

<x-button
    :variant="$variant"
    :size="$size"
    :icon-only="$iconOnly"
    x-data="{ copied: false, text: {{ \Illuminate\Support\Js::from((string) $text) }} }"
    x-on:click="
        const done = () => { copied = true; setTimeout(() => copied = false, 1600) };
        const fallback = () => {
            const area = Object.assign(document.createElement('textarea'), { value: text });
            area.setAttribute('readonly', '');
            area.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
            document.body.appendChild(area);
            area.select();
            try { document.execCommand('copy'); done() } finally { area.remove() }
        };
        navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(text).then(done, fallback) : fallback();
    "
    :aria-label="$label"
    {{ $attributes }}
>
    <i class="bx text-lg" :class="copied ? 'bx-check' : 'bx-copy'"></i>
    @unless ($iconOnly)
        <span x-text="copied ? @js($copiedLabel) : @js($label)">{{ $label }}</span>
    @endunless
</x-button>
