import type { RouterConfig } from '@nuxt/schema';

/** Pages of the eLMS that the portal has too. Its first page is components/landing/Portal.vue. */
const SHARED = ['index', 'new-password'];

export default <RouterConfig>{
  /** On its own domain the portal has short addresses, like /grades, and nothing of the eLMS. The names stay the same. */
  routes: (scanned) => {
    if (!useSite().isPortal) return scanned;
    return scanned.flatMap((route) => {
      const name = String(route.name ?? '');
      if (SHARED.includes(name)) return [route];
      return name.startsWith('portal-') ? [{ ...route, path: route.path.replace(/^\/portal/, '') }] : [];
    });
  },
};
