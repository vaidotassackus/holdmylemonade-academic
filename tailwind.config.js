import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import typography from '@tailwindcss/typography';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
                // v3 look: Google Sans Flex, self-hosted (@font-face in
                // resources/css/v3.css); the system's faces stand in while it loads.
                'v3-display': ['"Google Sans Flex"', 'ui-rounded', '"SF Pro Rounded"', ...defaultTheme.fontFamily.sans],
                'v3-text': ['"Google Sans Flex"', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // v3 look: the values live in resources/css/v3.css as CSS
                // variables, so one class serves the light and the dark theme.
                v3: {
                    ground: 'rgb(var(--v3-ground) / <alpha-value>)',
                    card: 'rgb(var(--v3-card) / <alpha-value>)',
                    line: 'rgb(var(--v3-line) / <alpha-value>)',
                    text: 'rgb(var(--v3-text) / <alpha-value>)',
                    muted: 'rgb(var(--v3-muted) / <alpha-value>)',
                    button: 'rgb(var(--v3-button) / <alpha-value>)',
                    'on-button': 'rgb(var(--v3-on-button) / <alpha-value>)',
                    // The same in both themes, always with ink on them.
                    ink: '#151515',
                    milk: '#FBF8F1',
                    lemon: '#FFE58F',
                    mint: '#BFEBD2',
                    sky: '#C4DCFF',
                    berry: '#FFCCD9',
                    peach: '#FFD5B8',
                    lilac: '#DCD2FF',
                    screen: '#141414',
                    'led-dim': '#262626',
                },
            },
        },
    },

    plugins: [forms, typography],
};
