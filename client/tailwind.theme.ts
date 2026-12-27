// ENJ brand tokens, taken from the school seal. Change colors and fonts here only.

export const colors = {
    // One color per course in the calendar. The name is always next to it.
    course: {
        1: '#6FA35A',
        2: '#E8A917',
        3: '#4F93CE',
        4: '#D96C5B',
        5: '#9A7FD1',
        6: '#35A79C',
        7: '#D687B4',
        8: '#A98657',
    },

    // Laurel green
    primary: {
        DEFAULT: '#3D7031',
        50: '#F1F7EE',
        100: '#DFECD8',
        200: '#BFD9B3',
        300: '#97BF86',
        400: '#6FA35A',
        500: '#4F8A3D',
        600: '#3D7031',
        700: '#325A29',
        800: '#294823',
        900: '#203A1C',
    },
    // Night navy
    secondary: {
        DEFAULT: '#0C2B4B',
        50: '#F3F6FA',
        100: '#E3EBF3',
        200: '#CFE0EE',
        300: '#9DB9D2',
        400: '#5F86AC',
        500: '#346690',
        600: '#1F4D7A',
        700: '#163B61',
        800: '#0C2B4B',
        900: '#081E36',
    },
    // Lettering gold
    accent: {
        DEFAULT: '#F6B91A',
        50: '#FFF9E8',
        100: '#FFEFC2',
        200: '#FFE294',
        300: '#FFD766',
        400: '#FBC83D',
        500: '#F6B91A',
        600: '#D09508',
        700: '#9C6D08',
    },
    page: '#F3F6F8',
    danger: {
        DEFAULT: '#B42318',
        light: '#FEF1F0',
    },
};

export const fontFamily = {
    sans: ['Poppins', 'ui-sans-serif', 'system-ui', 'sans-serif'],
};

// Colors of the logged-in pages, used as app-bg, app-card, app-ink and so on.
export const appThemes = {
    light: {
        bg: '#F3F6F8',
        card: '#FFFFFF',
        raised: '#E9EFF4',
        line: '#D3DEE8',
        ink: '#0C2B4B',
        muted: '#3F5D7C',
        link: '#325A29',
        danger: '#B42318',
    },
    dark: {
        bg: '#0A1520',
        card: '#122334',
        raised: '#1B3147',
        line: '#27405A',
        ink: '#F1F6FA',
        muted: '#A9BCCE',
        link: '#97BF86',
        danger: '#F7A19A',
    },
};
