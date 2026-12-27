import type { School } from '~/api/types';

/** The schools this person works for, or all of them for super admins. Only for the admin area. They load by themselves, `load(true)` asks for them again. */
export const useSchools = () => {
  const user = useUser();
  const { data, error, refresh } = useApi<School[]>('/api/schools', isDeskRole(user.value?.role));
  return {
    schools: computed(() => data.value ?? []),
    data,
    error,
    load: async (force = false) => {
      if (force || !data.value) await refresh();
    },
    /** Whether choosing a school makes sense. */
    hasMany: computed(() => (data.value?.length ?? 0) > 1),
  };
};
