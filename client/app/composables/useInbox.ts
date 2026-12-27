import type { Notification } from '~/api/types';

/** The numbers on the bell and the envelope, and the latest notifications. Loaded in the browser only. */
export const useInbox = () => {
  const { data, error, refresh } = useAsyncData(
    'notifications',
    () => apiRequest<{ data: Notification[]; unread: number; unread_messages: number }>('/api/notifications'),
    { server: false, lazy: true },
  );
  return {
    data,
    error,
    refresh,
    unread: computed(() => data.value?.unread ?? 0),
    unreadMessages: computed(() => data.value?.unread_messages ?? 0),
  };
};
