import type { Term } from '~/api/types';

/** School years and semesters, newest first, only for the admin area. They load by themselves, `load(true)` asks for them again. */
export const useTerms = () => {
  const today = useToday();
  const { data, error, refresh } = useApi<Term[]>('/api/terms');
  return {
    terms: computed(() => data.value ?? []),
    data,
    error,
    load: async (force = false) => {
      if (force || !data.value) await refresh();
    },
    /** The open term of today, or else the newest open one. */
    currentTerm: computed(() => {
      const open = data.value?.filter((term) => term.is_open) ?? [];
      return open.find((term) => term.starts_on <= today.value && term.ends_on >= today.value) ?? open[0];
    }),
  };
};
