import type { OwnEnrollment } from '~/api/types';

/** The enrollments of the student who is logged in, and the one the pages of the portal are about: of the term that is going on now, or else the newest, unless another is chosen. */
export const usePortal = () => {
  const { data, error, refresh } = useApi<OwnEnrollment[]>('/api/own-enrollments');
  const today = useToday();
  /** Stays the same when going to another page. */
  const chosen = useState('portal-term', () => '');
  const enrollment = computed(() => {
    const all = data.value ?? [];
    return all.find(({ uuid }) => uuid === chosen.value) ?? all.find(({ term }) => term.starts_on <= today.value && today.value <= term.ends_on) ?? all[0];
  });
  return { enrollments: data, enrollment, chosen, today, error, refresh };
};
