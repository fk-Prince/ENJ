<script setup lang="ts">
import type { Person } from '~/api/types';

/** Choose people from all accounts. Chosen people are listed first, and stay chosen while you search. */
const chosen = defineModel<Person[]>({ required: true });
const props = defineProps<{ label: string; role?: string; /** Accounts to leave out. */ hidden?: string[] }>();

const search = ref('');
const found = ref<Person[]>([]);
const more = ref(0);
const problem = ref('');

let timer: ReturnType<typeof setTimeout> | undefined;
let latest = 0;
const load = async () => {
  const mine = ++latest;
  try {
    const page = await userPage({ role: props.role, search: search.value.trim() });
    if (mine !== latest) return;
    found.value = page.data.filter((person) => person.is_active && !props.hidden?.includes(person.uuid));
    more.value = page.meta.total - page.data.length;
    problem.value = '';
  } catch (error) {
    if (mine === latest) problem.value = errorText(error);
  }
};
watch(search, () => {
  clearTimeout(timer);
  timer = setTimeout(load, 250);
});
onMounted(load);
onBeforeUnmount(() => clearTimeout(timer));

const isChosen = (person: Person) => chosen.value.some((item) => item.uuid === person.uuid);
const list = computed(() => (search.value.trim() ? found.value : [...chosen.value, ...found.value.filter((person) => !isChosen(person))]));
const toggle = (person: Person) => {
  chosen.value = isChosen(person) ? chosen.value.filter((item) => item.uuid !== person.uuid) : [...chosen.value, person];
};
</script>

<template>
  <fieldset>
    <legend class="text-sm font-semibold">{{ label }} <span class="font-normal text-app-muted">{{ chosen.length }} chosen</span></legend>
    <AppSearch v-model="search" :label="`Search ${label.toLowerCase()}`" placeholder="Search by name or email" class="mt-1.5" @keydown.enter.prevent />
    <ul v-if="list.length" class="mt-2 max-h-56 overflow-y-auto rounded-lg border-[1.5px] border-app-line">
      <li v-for="person in list" :key="person.uuid">
        <label class="flex min-h-11 cursor-pointer items-center gap-3 px-3 py-1.5 text-sm hover:bg-app-raised">
          <input type="checkbox" class="app-check" :checked="isChosen(person)" @change="toggle(person)" />
          <span class="min-w-0"><span class="block truncate font-medium">{{ person.name }}</span><span class="block text-app-muted">{{ person.detail }}</span></span>
        </label>
      </li>
    </ul>
    <p v-else class="mt-2 text-sm text-app-muted">{{ search ? 'Nobody matches.' : 'Nobody to choose. Add their accounts first.' }}</p>
    <p v-if="problem" role="alert" class="mt-2 text-sm text-app-danger">{{ problem }}</p>
    <p v-else-if="more > 0" class="mt-2 text-sm text-app-muted">{{ more }} more. Search to find them.</p>
  </fieldset>
</template>
