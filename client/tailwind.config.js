/** @type {import('tailwindcss').Config} */

import plugin from 'tailwindcss/plugin';
import { appThemes, colors, fontFamily } from './tailwind.theme';

const channels = (hex) => hex.match(/\w\w/g).map((pair) => parseInt(pair, 16)).join(' ');
const toVariables = (theme) =>
    Object.fromEntries(Object.entries(theme).map(([name, hex]) => [`--app-${name}`, channels(hex)]));

const app = Object.fromEntries(
    Object.keys(appThemes.light).map((name) => [name, `rgb(var(--app-${name}) / <alpha-value>)`]),
);

export default {
    content: ['./app/**/*.{vue,js,ts}', './nuxt.config.{js,ts}'],
    theme: {
        extend: {
            colors: { ...colors, app },
            fontFamily,
            spacing: {
                header: '4.375rem',
                sidebar: '13.5rem',
            },
            transitionTimingFunction: {
                'out-expo': 'cubic-bezier(0.16, 1, 0.3, 1)',
            },
        },
    },
    plugins: [
        plugin(({ addBase }) =>
            addBase({
                ':root': toVariables(appThemes.light),
                "[data-theme='dark']": { ...toVariables(appThemes.dark), colorScheme: 'dark' },
            }),
        ),
    ],
};
