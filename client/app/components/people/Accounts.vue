<script setup lang="ts">
import type { Role, User } from '~/api/types';

/** Accounts to add and change. With `role`: only of that kind, or 'all'. With `roles`: tabs to choose one of these. Staff have their own pages for that, students and parents a popup. */
const props = defineProps<{ role?: string; roles?: Role[] }>();
const me = useUser();

// In the address, so someone comes back to the same tab from the page of an employee.
const query = useRoute().query;
const role = ref(props.roles ? props.roles.find((item) => item === query.role) ?? props.roles[0] : props.role === 'all' ? undefined : (props.role as Role | undefined));
watch(role, (chosen) => navigateTo({ query: { ...query, role: chosen } }, { replace: true }));
const tabs = computed(() => (props.roles ?? []).map((id) => ({ id, label: `${roleLabel(id)}s` })));
const staffRoles = PERSONNEL_ROLES.filter((item) => canManageAccount(me.value?.role, item));
const isStaffTab = computed(() => isEmployeeRole(role.value));
/** Among all accounts there is a button for both. */
const addStaff = computed(() => {
  const kind = isStaffTab.value ? role.value : !role.value ? staffRoles[0] : undefined;
  return kind && { to: { path: '/admin/personnel/new', query: { role: kind, ...(showSchool.value && school.value ? { school: school.value } : {}) } }, label: role.value || staffRoles.length === 1 ? `Add ${roleLabel(kind).toLowerCase()}` : 'Add employee' };
});
const addLabel = computed(() => (role.value ? `Add ${roleLabel(role.value).toLowerCase()}` : 'Add student or parent'));
const emptyText = computed(() => {
  if (search.value.trim() || (showSchool.value && school.value)) return 'Nobody matches. Try part of a name or email.';
  return `No accounts here yet. Use ${isStaffTab.value ? addStaff.value?.label : addLabel.value} to make one.`;
});
const pageOf = (person: User) => (canManageAccount(me.value?.role, person.role) && isEmployeeRole(person.role) ? personnelPath(person.uuid) : userPath(person.uuid));

const { schools, hasMany } = useSchools();
const school = ref('');
const showSchool = computed(() => hasMany.value && (!role.value || needsSchool(role.value)));
const schoolItems = computed(() => [{ value: '', label: 'All schools' }, ...schools.value.map((item) => ({ value: item.uuid, label: item.name }))]);

const search = ref('');
const load = (page?: number) => userPage({
  role: role.value,
  search: search.value.trim(),
  page,
  ...(showSchool.value && school.value ? { school: school.value } : {}),
});
const { data, error, refresh } = useAsyncData(() => `users-${role.value ?? 'all'}-${showSchool.value ? school.value : ''}`, () => load(), { lazy: true });

let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
  clearTimeout(timer);
  timer = setTimeout(() => refresh(), 250);
});
onBeforeUnmount(() => clearTimeout(timer));

const problem = ref('');
const showMore = async () => {
  const before = data.value;
  if (!before) return;
  problem.value = '';
  try {
    const next = await load(before.meta.current_page + 1);
    // Someone may have searched for something else in the meantime.
    if (data.value === before) data.value = { data: [...before.data, ...next.data], meta: next.meta };
  } catch (failure) {
    problem.value = errorText(failure);
  }
};

/** Not set: closed. Null: a new account. */
const editing = ref<User | null>();
const saved = (person: User) => {
  useToast().success(editing.value ? `Saved ${person.name}.` : `Added ${person.name}.`);
  editing.value = undefined;
  void refresh();
};
</script>

<template>
  <div>
    <AppPillTabs v-if="role && tabs.length > 1" v-model="role" :tabs="tabs" label="Accounts" panel="accounts" class="mb-5" />
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div class="flex w-full flex-wrap items-end gap-4 sm:w-auto">
        <AppSearch v-model="search" label="Find a person" placeholder="Search by name or email" class="w-full sm:w-80" />
        <AppCombobox v-if="showSchool" v-model="school" label="School" :items="schoolItems" :search="schools.length > 8" class="w-full sm:w-64" />
      </div>
      <div class="flex flex-wrap gap-3">
        <NuxtLink v-if="addStaff" :to="addStaff.to" class="gap-2 !px-5" :class="isStaffTab ? 'pill-primary' : 'app-button'"><AppIcon name="plus" class="!size-4" />{{ addStaff.label }}</NuxtLink>
        <button v-if="!isStaffTab" type="button" class="pill-primary gap-2 !px-5" @click="editing = null"><AppIcon name="plus" class="!size-4" />{{ addLabel }}</button>
      </div>
    </div>

    <div id="accounts" :role="tabs.length > 1 ? 'tabpanel' : undefined" :aria-labelledby="tabs.length > 1 ? `tab-${role}` : undefined">
      <AppLoad :data="data" :error="error" what="accounts" class="mt-5" @retry="refresh()">
        <PeopleList v-if="data?.data.length" :people="data.data" :show-school="showSchool" accounts :to="pageOf" class="mt-5">
          <template #actions="{ person }">
            <template v-if="canManageAccount(me?.role, person.role)">
              <NuxtLink v-if="isEmployeeRole(person.role)" :to="personnelPath(person.uuid, 'edit')" class="app-icon-button" title="Edit" :aria-label="`Edit ${person.name}`"><AppIcon name="edit" class="!size-4" /></NuxtLink>
              <button v-else type="button" class="app-icon-button" title="Edit" :aria-label="`Edit ${person.name}`" @click="editing = person"><AppIcon name="edit" class="!size-4" /></button>
            </template>
          </template>
        </PeopleList>
        <p v-else class="mt-6 text-app-muted">{{ emptyText }}</p>
        <button v-if="data && data.meta.current_page < data.meta.last_page" type="button" class="app-button mt-5" @click="showMore">Show more</button>
        <p v-if="problem" role="alert" class="mt-3 text-sm text-app-danger">{{ problem }}</p>
      </AppLoad>
    </div>

    <PeopleForm v-if="editing !== undefined" :person="editing" :role="role" :roles="roles" @close="editing = undefined" @saved="saved" />
  </div>
</template>
