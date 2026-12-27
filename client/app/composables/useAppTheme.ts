/** Light or dark look of the logged-in pages. The portal has its own, and starts light. Remembered for a year. */
export const useAppTheme = (isPortal = false) =>
  useCookie<'light' | 'dark'>(isPortal ? 'enj-portal-theme' : 'enj-theme', {
    default: () => (isPortal ? 'light' : 'dark'),
    maxAge: 60 * 60 * 24 * 365,
    sameSite: 'lax',
  });
