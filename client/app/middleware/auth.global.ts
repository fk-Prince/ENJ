import { ApiError, BaseService } from '~/api/BaseService';
import type { User } from '~/api/types';

/** Laravel's session and "remember me" cookies. Without one, nobody can be logged in. */
const hasLoginCookie = () => /(session|remember_)[^=;]*=/i.test(useRequestHeaders(['cookie']).cookie ?? '');

/** Logged out, only the landing page and the page of a password link open. Logged in, the landing page goes to the page someone starts on. */
export default defineNuxtRouteMiddleware(async (to) => {
  // The link says whose password it is, so it doesn't matter who is logged in here.
  if (to.name === 'reset-password') return;
  const { isPortal, linkTo } = useSite();
  const page = String(to.name ?? '');
  const isPortalPage = /^portal(-|$)/.test(page);
  // The portal can have its own website. Then its pages aren't here.
  if (isPortalPage && !isPortal && linkTo(to.path) !== to.path) return navigateTo(linkTo(to.fullPath), { external: true });
  const user = useUser();
  const isLanding = to.path === '/';
  // The server doesn't know yet who is visiting. In the browser that is already clear for the landing page.
  const mustAsk = !user.value && (isLanding ? import.meta.server && hasLoginCookie() : true);

  if (mustAsk) {
    try {
      const { data } = await new BaseService().request<{ data: User }>('/api/auth/me', 'GET');
      user.value = data;
    } catch (error) {
      if (isLanding) return;
      const status = error instanceof ApiError ? error.status : undefined;
      return navigateTo({ path: '/', query: { login: status === 401 ? 'needed' : status === 429 ? 'busy' : 'offline' } });
    }
  }
  const role = user.value?.role;
  // The website of the portal is only for students. Its landing page says that to the others.
  if (isPortal && role && role !== 'student') return isLanding ? undefined : navigateTo('/', { replace: true });
  // The first password is easy to guess, so nothing else opens before they chose their own.
  const isChoosing = to.path === '/new-password';
  if (user.value?.must_change_password) return isChoosing ? undefined : navigateTo('/new-password', { replace: true });
  if (isChoosing) return navigateTo(homePath(role), { replace: true });
  if (isLanding && role) return navigateTo(homePath(role), { replace: true });

  // The API refuses the rest too. This only keeps people away from pages that can't work for them.
  if (isPortalPage && role !== 'student') return navigateTo(homePath(role), { replace: true });
  if (!/^admin(-|$)/.test(page)) return;
  if (!isDeskRole(role)) return navigateTo('/home', { replace: true });
  const isPayments = /^admin-payments(-|$)/.test(page);
  if (role === 'school_cashier') return isPayments ? undefined : navigateTo(homePath(role), { replace: true });
  // Registrars only look at the rooms.
  if (/^admin-rooms-(new|uuid-edit)$/.test(page) && !isAdminRole(role)) return navigateTo('/admin/rooms', { replace: true });
  const isAllowed = /^admin-(schools|programs|announcements|page)(-|$)/.test(page) ? role === 'super_admin' : !(isPayments || /^admin-personnel(-|$)/.test(page)) || isAdminRole(role);
  if (!isAllowed) return navigateTo('/admin', { replace: true });
});
