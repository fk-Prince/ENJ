import type { Settings, User } from '~/api/types';

type Changes = { [Group in keyof Settings]?: Partial<Settings[Group]> };

/** The settings of the logged-in person. Only what changed is sent. */
export const useSettings = () => {
  const user = useUser();
  const form = useForm();
  const change = (changes: Changes) => form.submit(async () => {
    const { data } = await apiRequest<{ data: User }>('/api/settings', 'PUT', changes);
    user.value = data;
    useToast().success('Saved your settings.');
  });
  return { settings: computed(() => user.value?.settings), change, ...form };
};
