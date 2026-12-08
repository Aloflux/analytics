{{--
    Grafana-style auto-refresh. The choice is remembered per browser and
    reloads the page on that interval while the tab is visible and no
    form field has focus.
--}}
<div
    x-data="{
        options: { 0: 'Off', 30: '30s', 60: '1m', 300: '5m', 900: '15m' },
        every: Number(localStorage.getItem('autoRefresh') || 0),
        timer: null,
        set(seconds) {
            this.every = Number(seconds);
            localStorage.setItem('autoRefresh', this.every);
            this.schedule();
        },
        schedule() {
            clearTimeout(this.timer);
            if (! this.every) return;
            this.timer = setTimeout(() => {
                const busy = document.hidden || document.activeElement?.matches('input, select, textarea');
                busy ? this.schedule() : window.location.reload();
            }, this.every * 1000);
        },
    }"
    x-init="schedule()"
    class="relative"
    @click.outside="$refs.menu.hidden = true"
>
    <button
        type="button"
        class="btn btn-secondary"
        :class="every && '!text-accent'"
        @click="$refs.menu.hidden = ! $refs.menu.hidden"
        title="Auto-refresh"
    >
        <i class="bx bx-refresh" :class="every && 'bx-spin [animation-duration:3s]'"></i>
        <span x-text="every ? options[every] : 'Auto-refresh'">Auto-refresh</span>
    </button>
    <div x-ref="menu" hidden class="absolute end-0 z-50 mt-2 w-40 rounded-xl border border-line bg-surface p-1 shadow-pop">
        <template x-for="(label, seconds) in options" :key="seconds">
            <button type="button" class="menu-item" @click="set(seconds); $refs.menu.hidden = true">
                <span class="flex-1" x-text="seconds == 0 ? 'Off' : 'Every ' + label"></span>
                <i class="bx bx-check text-lg text-accent" x-show="every == seconds"></i>
            </button>
        </template>
    </div>
</div>
