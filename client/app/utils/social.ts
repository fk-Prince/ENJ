import type { SocialSite } from '~/api/types';

/** People only fill in their name on the site, so the link always goes to the real site. */
export const socialSites: { id: SocialSite; label: string; address: string }[] = [
  { id: 'facebook', label: 'Facebook', address: 'facebook.com/' },
  { id: 'instagram', label: 'Instagram', address: 'instagram.com/' },
  { id: 'x', label: 'X', address: 'x.com/' },
  { id: 'linkedin', label: 'LinkedIn', address: 'linkedin.com/in/' },
];
