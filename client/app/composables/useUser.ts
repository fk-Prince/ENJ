import type { User } from '~/api/types';

/** The logged-in person. Filled by middleware/auth.global.ts and by the login popup. */
export const useUser = () => useState<User | null>('user', () => null);
