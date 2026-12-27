export interface Page<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number };
}

/**
 * A long list that comes in pages. It loads again when the filters change, a moment after someone stops typing.
 * Filters that are null: wait, something they need isn't there yet.
 */
export const usePagedList = <T>(url: string, filters: () => Record<string, string> | null) => {
  const data = shallowRef<Page<T>>();
  const error = shallowRef<unknown>();
  const isLoading = ref(true);
  let latest = 0;
  let timer: ReturnType<typeof setTimeout> | undefined;

  const load = async (page = 1) => {
    const chosen = filters();
    if (!chosen) return;
    // An answer that comes after a newer question is not for this list anymore.
    const mine = ++latest;
    isLoading.value = true;
    error.value = undefined;
    try {
      const set = Object.fromEntries(Object.entries(chosen).filter(([, value]) => value));
      const next = await apiRequest<Page<T>>(url, 'GET', { ...set, page });
      if (mine !== latest) return;
      data.value = page === 1 ? next : { ...next, data: [...(data.value?.data ?? []), ...next.data] };
    } catch (failure) {
      if (mine !== latest) return;
      error.value = failure;
      // The old rows don't belong to the new filters.
      if (page === 1) data.value = undefined;
    }
    isLoading.value = false;
  };

  watch(() => JSON.stringify(filters()), (_, before) => {
    clearTimeout(timer);
    latest++;
    isLoading.value = true;
    timer = setTimeout(load, before === 'null' ? 0 : 250);
  });
  onMounted(() => load());
  onBeforeUnmount(() => clearTimeout(timer));

  return {
    data,
    error,
    isLoading,
    refresh: () => load(),
    loadMore: () => load((data.value?.meta.current_page ?? 0) + 1),
  };
};
