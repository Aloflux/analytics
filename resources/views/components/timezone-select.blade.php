@props(['name' => 'timezone', 'selected' => 'UTC'])

@php
    $timezones = timezone_identifiers_list();
@endphp

<div
    x-data="{
        open: false,
        query: '',
        selected: @js($selected),
        options: @js($timezones),
        get filtered() {
            const q = this.query.trim().toLowerCase();
            if (q === '') return this.options;
            return this.options.filter((tz) => tz.toLowerCase().includes(q));
        },
        choose(tz) {
            this.selected = tz;
            this.query = '';
            this.open = false;
        },
    }"
    x-on:click.outside="open = false"
    class="relative"
>
    <input type="hidden" name="{{ $name }}" :value="selected">

    <button
        type="button"
        {{ $attributes->merge(['class' => 'input flex items-center justify-between text-start']) }}
        @click="open = !open; query = ''; $nextTick(() => $refs.search.focus())"
        :aria-expanded="open"
        aria-haspopup="listbox"
    >
        <span class="flex items-center gap-2 truncate"><i class="bx bx-world text-base text-ink-3"></i><span x-text="selected"></span></span>
        <i class="bx bx-chevron-down text-lg text-ink-3"></i>
    </button>

    <div
        x-show="open"
        x-cloak
        class="absolute z-20 mt-1.5 w-full overflow-hidden rounded-lg border border-line bg-surface shadow-pop"
    >
        <div class="border-b border-line p-2">
            <input
                type="text"
                x-ref="search"
                x-model="query"
                x-on:keydown.escape="open = false"
                placeholder="Search timezones..."
                class="input py-1.5"
            >
        </div>

        <ul role="listbox" class="max-h-60 overflow-auto p-1 text-sm">
            <template x-for="tz in filtered" :key="tz">
                <li
                    role="option"
                    @click="choose(tz)"
                    :aria-selected="tz === selected"
                    class="flex cursor-pointer items-center justify-between rounded-md px-2.5 py-1.5 text-ink-2 hover:bg-subtle hover:text-ink"
                    :class="tz === selected ? 'bg-accent-soft font-medium !text-accent-ink' : ''"
                    x-text="tz"
                ></li>
            </template>

            <li x-show="filtered.length === 0" x-cloak class="px-2.5 py-1.5 text-ink-3">
                No matching timezones
            </li>
        </ul>
    </div>
</div>
