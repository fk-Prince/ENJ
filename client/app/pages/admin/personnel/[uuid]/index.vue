<script setup lang="ts">
import type { ClassRow, PasswordLink, User } from '~/api/types';

/** Someone who works here: their details, ID, slip and password link. */
definePageMeta({ layout: 'admin' });

const { data: person, error, refresh } = useApi<User>(`/api/users/${useRoute().params.uuid}`);
useSeoMeta({ title: () => `${person.value?.name ?? 'Employee'} | ENJ Universal Skills Development Institute` });

const me = useUser();
const isMe = computed(() => !!person.value && person.value.uuid === me.value?.uuid);
const canChange = computed(() => !!person.value && canManageAccount(me.value?.role, person.value.role));

const canChangeLogin = computed(() => canChange.value && !isMe.value && person.value?.can_change_login !== false);

const { stopping, stop, toggle } = useActive<User>('/api/users', ({ name }) => name, refresh);

/** Right after someone was added. Forgotten when you leave. */
const links = useState<Record<string, PasswordLink>>('password-links', () => ({}));
const link = computed(() => (person.value ? links.value[person.value.uuid] : undefined));
onBeforeUnmount(() => { links.value = {}; });

const slip = useTemplateRef('slip');
const { schools } = useSchools();
const school = computed(() => schools.value.find(({ uuid }) => uuid === person.value?.schools?.[0]?.uuid));
const { currentTerm, load: loadTerms } = useTerms();
/** Only for the slip of a teacher, and loaded each time, so what is on paper is what is saved. */
const classes = ref<ClassRow[]>();
const isPreparing = ref(false);
const printSlip = async () => {
  if (!person.value || isPreparing.value) return;
  isPreparing.value = true;
  try {
    if (person.value.role === 'teacher') {
      await loadTerms();
      classes.value = await loadAll<ClassRow>('/api/classes', { teacher: person.value.uuid, term: currentTerm.value?.uuid });
    }
    await slip.value?.print();
  } catch (problem) {
    useToast().error("Couldn't make the slip.", errorText(problem));
  }
  isPreparing.value = false;
};
const card = useTemplateRef('card');
</script>

<template>
  <div>
    <NuxtLink :to="{ path: '/admin/personnel', query: { role: person?.role } }" class="-ml-2 inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline"><AppIcon name="left" class="!size-3.5" />Personnel</NuxtLink>
    <AppLoad :data="person" :error="error" what="this employee" class="mt-2" @retry="refresh()">
      <!-- A student or parent has their own page. -->
      <p v-if="person && !isEmployeeRole(person.role)" class="py-4 text-app-muted">{{ person.name }} doesn't work here. <NuxtLink :to="userPath(person.uuid)" class="font-medium text-app-link underline underline-offset-4">Open their profile</NuxtLink></p>
      <div v-else-if="person" class="mt-1 grid grid-cols-1 gap-x-10 gap-y-7 lg:grid-cols-[minmax(0,1fr)_17rem] lg:grid-rows-[auto_1fr]">
        <header class="min-w-0">
          <h1 class="text-balance break-words text-2xl font-semibold leading-tight sm:text-3xl">{{ person.name }}</h1>
          <p class="mt-2 break-words text-app-muted">{{ [jobTitle(person), branchesLabel(person)].filter(Boolean).join(', ') }}</p>
          <ul aria-label="Details" class="mt-3 flex flex-wrap gap-1.5 text-xs font-medium [&>li]:rounded-md [&>li]:px-2.5 [&>li]:py-1">
            <li v-if="person.employee_number" class="bg-app-raised tabular-nums">{{ person.employee_number }}</li>
            <li :class="person.is_active ? 'bg-primary-600 text-white' : 'bg-accent-400 text-secondary-900'">{{ person.is_active ? 'Active' : "Inactive, can't log in" }}</li>
          </ul>
          <div class="mt-5 flex flex-wrap gap-2.5">
            <button v-if="link" type="button" class="pill-primary gap-2 !px-5" :aria-disabled="isPreparing" @click="printSlip"><AppIcon name="print" class="!size-4" />Print slip</button>
            <NuxtLink v-if="canChange" :to="personnelPath(person.uuid, 'edit')" class="app-button gap-2 !px-5"><AppIcon name="edit" class="!size-4" />Edit</NuxtLink>
            <button v-if="!link" type="button" class="app-button gap-2 !px-5" :aria-disabled="isPreparing" @click="printSlip"><AppIcon name="print" class="!size-4" />Print slip</button>
            <button type="button" class="app-button gap-2 !px-5" @click="card?.print()"><AppIcon name="card" class="!size-4" />Print ID</button>
            <button v-if="canChangeLogin" type="button" class="app-button gap-2 !px-5" @click="toggle(person)"><AppIcon :name="person.is_active ? 'archive' : 'undo'" class="!size-4" />{{ person.is_active ? 'Make inactive' : 'Make active' }}</button>
          </div>
          <PersonnelPasswordLink v-if="canChangeLogin && person.uses_password !== false" :person="person" :class="link || person.has_password === false ? 'mt-6' : 'mt-2'" @changed="refresh()" />
        </header>

        <PersonnelIdCard :person="person" class="mx-auto lg:row-span-2 lg:mx-0" />
        <PersonnelDetails :person="person" class="self-start" />
      </div>
    </AppLoad>

    <template v-if="person">
      <AppPaper ref="slip"><PersonnelSlip :person="person" :link="link" :school="school" :term="person.role === 'teacher' ? currentTerm : undefined" :classes="classes" /></AppPaper>
      <AppPaper ref="card"><div class="p-[15mm]"><PersonnelIdCard :person="person" class="!w-[54mm] !max-w-none" /></div></AppPaper>
    </template>
    <AppConfirm v-if="stopping" title="Make account inactive?" button="Make inactive" safe :action="stop" @close="stopping = undefined">{{ stopping.name }} can't log in anymore. Nothing is deleted, and you can make the account active again at any time.</AppConfirm>
  </div>
</template>
