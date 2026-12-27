import type { Room } from '~/api/types';

/** The rooms for the schedule of a class, with when they are used in its term. */
export const useClassRooms = (rows: Ref<ScheduleRow[]>, of: () => { school?: string; term?: string }) => {
  const rooms = shallowRef<Room[]>([]);
  const error = ref('');
  const isLoading = ref(false);
  let latest = 0;

  const load = async () => {
    // An answer that comes after a newer question is not for this school and term anymore.
    const mine = ++latest;
    const { school, term } = of();
    error.value = '';
    isLoading.value = true;
    try {
      const found = await loadData<Room[]>('/api/rooms', { school: school || undefined, term: term || undefined });
      if (mine !== latest) return;
      rooms.value = found;
      for (const row of rows.value) if (!found.some(({ uuid }) => uuid === row.room_uuid)) row.room_uuid = '';
    } catch (failure) {
      if (mine !== latest) return;
      // When they were used may be about another term.
      rooms.value = rooms.value.map((room) => ({ ...room, times: [] }));
      error.value = errorText(failure);
    }
    isLoading.value = false;
  };
  /** Another school has other rooms. */
  const clear = () => {
    latest++;
    rooms.value = [];
    error.value = '';
    isLoading.value = false;
    for (const row of rows.value) row.room_uuid = '';
  };
  return { rooms, error, isLoading, load, clear };
};
