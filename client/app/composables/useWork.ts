import type { DueActivity } from '~/api/types';

/** For students: what they still have to hand in, first what is overdue. */
export const useToHandIn = () => {
  const overdue = useApi<DueActivity[]>('/api/activities/overdue');
  const upcoming = useApi<DueActivity[]>('/api/activities');
  return {
    data: computed(() => overdue.data.value && upcoming.data.value && [
      ...overdue.data.value.map((item) => ({ ...item, isOverdue: true })),
      ...upcoming.data.value.map((item) => ({ ...item, isOverdue: false })),
    ]),
    error: computed(() => overdue.error.value ?? upcoming.error.value),
    refresh: () => Promise.all([overdue.refresh(), upcoming.refresh()]),
  };
};

/** For teachers: what students handed in and is not graded yet, once for each class. */
export const useToGrade = () => useApi<DueActivity[]>('/api/activities/to-grade');
