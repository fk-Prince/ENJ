/** Makes something active again, or asks first before making it inactive: `stopping` is what it asks about. */
export const useActive = <T extends { uuid: string; is_active: boolean }>(url: string, nameOf: (item: T) => string, reload: () => Promise<unknown>) => {
  const toast = useToast();
  const stopping = shallowRef<T>();
  const change = async (item: T, isActive: boolean) => {
    await apiRequest(`${url}/${item.uuid}`, 'PUT', { is_active: isActive });
    toast.success(`${nameOf(item)} is ${isActive ? 'active' : 'inactive'} now.`);
    await reload();
  };
  return {
    stopping,
    stop: () => change(stopping.value!, false),
    toggle: async (item: T) => {
      if (item.is_active) {
        stopping.value = item;
        return;
      }
      try {
        await change(item, true);
      } catch (problem) {
        toast.error(`Couldn't make ${nameOf(item)} active.`, errorText(problem));
      }
    },
  };
};
