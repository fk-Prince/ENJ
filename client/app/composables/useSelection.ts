/** Ticked rows of a list. Rows that are no longer listed never count. */
export const useSelection = <T extends { uuid: string }>(items: () => T[]) => {
  const selected = ref<string[]>([]);
  const chosen = computed(() => items().map((item) => item.uuid).filter((uuid) => selected.value.includes(uuid)));
  const allChosen = computed(() => chosen.value.length > 0 && chosen.value.length === items().length);
  const toggleAll = () => {
    selected.value = allChosen.value ? [] : items().map((item) => item.uuid);
  };
  const clear = () => {
    selected.value = [];
  };
  return { selected, chosen, allChosen, toggleAll, clear };
};
