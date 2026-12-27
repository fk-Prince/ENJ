import type { Person } from '~/api/types';

type Found = Pick<Person, 'uuid' | 'name' | 'detail'>;

/** People for a combobox that searches on the server. The chosen one stays in the list. */
export const usePeopleSearch = <T extends Found>(load: (search: string) => Promise<T[]>, chosen: () => string) => {
  const people = shallowRef<Found[]>([]);
  let latest = 0;
  let timer: ReturnType<typeof setTimeout> | undefined;

  const run = async (search: string) => {
    const mine = ++latest;
    const found = await load(search).catch(() => []);
    if (mine !== latest) return;
    const kept = people.value.filter((person) => person.uuid === chosen() && !found.some((item) => item.uuid === person.uuid));
    people.value = [...kept, ...found];
  };
  const find = (search: string) => {
    clearTimeout(timer);
    timer = setTimeout(run, 250, search);
  };
  onMounted(() => run(''));
  onBeforeUnmount(() => clearTimeout(timer));

  return { find, items: computed(() => people.value.map((person) => ({ value: person.uuid, label: person.name, detail: person.detail }))) };
};
