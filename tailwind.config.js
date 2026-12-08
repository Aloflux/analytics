import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/**
 * Semantic colours are CSS variables (RGB triplets) defined in
 * resources/css/app.css, so light and dark themes share one set of classes.
 */
const token = (name) => `rgb(var(--${name}) / <alpha-value>)`;

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['"Instrument Sans"', ...defaultTheme.fontFamily.sans],
                mono: ['"JetBrains Mono"', ...defaultTheme.fontFamily.mono],
            },
            colors: {
                canvas: token('canvas'),
                surface: token('surface'),
                subtle: token('subtle'),
                line: {
                    DEFAULT: token('line'),
                    strong: token('line-strong'),
                },
                ink: {
                    DEFAULT: token('ink'),
                    2: token('ink-2'),
                    3: token('ink-3'),
                },
                accent: {
                    DEFAULT: token('accent'),
                    hover: token('accent-hover'),
                    soft: token('accent-soft'),
                    ink: token('accent-ink'),
                    fg: token('accent-fg'),
                },
                danger: {
                    DEFAULT: token('danger'),
                    soft: token('danger-soft'),
                },
                success: {
                    DEFAULT: token('success'),
                    soft: token('success-soft'),
                },
                warning: {
                    DEFAULT: token('warning'),
                    soft: token('warning-soft'),
                },
            },
            boxShadow: {
                card: '0 1px 2px 0 rgb(0 0 0 / 0.04)',
                pop: '0 12px 32px -8px rgb(0 0 0 / 0.18), 0 2px 6px -2px rgb(0 0 0 / 0.08)',
            },
            fontSize: {
                '2xs': ['0.6875rem', { lineHeight: '1rem' }],
            },
        },
    },

    plugins: [forms],
};
