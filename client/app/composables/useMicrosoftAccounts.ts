import type { MicrosoftAccount } from '~/api/types';

/** Of new students, by enrollment. Only in memory, and forgotten when the page is left. */
export const useMicrosoftAccounts = () => useState<Record<string, MicrosoftAccount>>('microsoft-accounts', () => ({}));
