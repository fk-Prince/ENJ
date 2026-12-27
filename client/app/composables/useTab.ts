/** The sub-page chosen in the address (?tab=id). Unknown or missing ids fall back to the first tab. */
export const useTab = <T extends { id: string; label: string }>(tabs: MaybeRefOrGetter<T[]>) => {
  const route = useRoute();
  return computed(() => toValue(tabs).find((tab) => tab.id === route.query.tab) ?? toValue(tabs)[0]!);
};
