/**
 * Which website this is: the eLMS, or the student portal on its own domain. Without NUXT_PUBLIC_PORTAL_URL
 * there is only the eLMS, with the portal at /portal. In an async function, call this before the first await.
 */
export const useSite = () => {
  const { portalUrl, siteUrl, portalApi, backendApi } = useRuntimeConfig().public;
  const isPortal = !!portalUrl && useRequestURL().hostname === new URL(portalUrl).hostname;

  /** Turns an address like /home or /portal/home into the right link: portal pages have no /portal on their own website, and links to the other website get its domain. */
  const linkTo = (path: string) => {
    if (!portalUrl) return path;
    const isPortalPage = /^\/portal(?=[/?#]|$)/i.test(path);
    const page = isPortalPage ? path.replace(/^\/portal/i, '') || '/' : path;
    if (isPortalPage === isPortal) return page;
    return (isPortalPage ? portalUrl : siteUrl) + page;
  };

  return {
    isPortal,
    linkTo,
    /** Where the browser finds the API. On the portal that is its own domain, because the login cookie belongs to that. */
    api: isPortal ? portalApi || portalUrl : backendApi,
  };
};
