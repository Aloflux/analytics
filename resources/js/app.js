import './bootstrap';

import Alpine from 'alpinejs';

const desktop = () => window.matchMedia('(min-width: 1024px)').matches;
const prefersDark = window.matchMedia('(prefers-color-scheme: dark)');

function applyTheme(mode) {
    const dark = mode === 'dark' || (mode === 'system' && prefersDark.matches);
    document.documentElement.classList.toggle('dark', dark);
    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { dark } }));
}

document.addEventListener('alpine:init', () => {
    Alpine.store('theme', {
        mode: localStorage.getItem('theme') || 'system',

        init() {
            prefersDark.addEventListener('change', () => {
                if (this.mode === 'system') applyTheme('system');
            });
        },

        set(mode) {
            this.mode = mode;
            localStorage.setItem('theme', mode);
            applyTheme(mode);
        },

        cycle() {
            const order = ['system', 'light', 'dark'];
            this.set(order[(order.indexOf(this.mode) + 1) % order.length]);
        },

        get icon() {
            return { system: 'bx-desktop', light: 'bx-sun', dark: 'bx-moon' }[this.mode];
        },

        get label() {
            return { system: 'System theme', light: 'Light theme', dark: 'Dark theme' }[this.mode];
        },
    });

    Alpine.data('shell', () => ({
        sidebarOpen: false,
        sidebarExpanded: localStorage.getItem('sidebarExpanded') !== 'false',

        toggleExpanded() {
            this.sidebarExpanded = ! this.sidebarExpanded;
            localStorage.setItem('sidebarExpanded', String(this.sidebarExpanded));
        },

        toggleSidebar() {
            if (desktop()) {
                this.toggleExpanded();
                return;
            }

            this.sidebarOpen = ! this.sidebarOpen;
        },

        sidebarIsOpen() {
            return desktop() ? this.sidebarExpanded : this.sidebarOpen;
        },
    }));
});

window.Alpine = Alpine;

Alpine.start();
