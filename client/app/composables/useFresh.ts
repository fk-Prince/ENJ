import type { Ref } from 'vue';

/** For a form that starts from loaded data: loads it again first, so an older copy never overwrites newer changes. */
export const useFresh = (load: () => Promise<unknown>, error: Ref<unknown>) => {
  const isFresh = ref(false);
  const reload = async () => {
    await load();
    isFresh.value = !error.value;
  };
  onMounted(reload);
  return { isFresh, reload };
};
