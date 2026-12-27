<script setup lang="ts">
import type { Role, User } from '~/api/types';

type Level = NonNullable<User['level']>;

/** Adds or edits a student or parent. Personnel have their own pages, see personnelPath. */
const props = defineProps<{ person: User | null; role?: string; /** Which kinds of accounts to choose from. */ roles?: Role[] }>();
const emit = defineEmits<{ close: []; saved: [person: User] }>();

const person = props.person;
const me = useUser();
// A student can't become a parent later: that is a new account.
const roles = ROLES.filter(({ value }) => !isEmployeeRole(value) && canManageAccount(me.value?.role, value)
  && (props.roles?.includes(value) ?? true)
  && (!person || value === person.role));
const form = reactive({
  role: person?.role ?? roles.find((role) => role.value === props.role)?.value ?? 'student',
  school_uuid: person?.school?.uuid ?? '',
  first_name: person?.first_name ?? '',
  middle_name: person?.middle_name ?? '',
  last_name: person?.last_name ?? '',
  suffix: person?.suffix ?? '',
  email: person?.email ?? '',
  level: (person?.level ?? 'tech_voc') as Level,
  year_level: person?.year_level ?? null,
  is_active: person?.is_active ?? true,
});
const photo = ref<File>();
const { saving, message, errors, submit } = useForm();

const { schools, hasMany } = useSchools();
const asksSchool = computed(() => hasMany.value && needsSchool(form.role));
const LEVELS: { value: Level; label: string }[] = [{ value: 'tech_voc', label: 'Tech-voc' }, { value: 'senior_high', label: 'Senior high school' }, { value: 'college', label: 'College' }];
const YEARS: Record<Level, number[]> = { senior_high: [11, 12], college: [1, 2, 3, 4, 5], tech_voc: [] };
const years = computed(() => YEARS[form.level]);
watch(years, (list) => {
  if (!list.includes(form.year_level ?? 0)) form.year_level = list[0] ?? null;
});

const save = async () => {
  let saved: User | undefined;
  const done = await submit(async () => {
    const { role, first_name, middle_name, last_name, suffix, email, is_active } = form;
    const data = {
      role, first_name, middle_name, last_name, suffix, email, is_active,
      ...(role === 'student' ? { level: form.level, ...(form.year_level ? { year_level: form.year_level } : {}) } : {}),
      ...(asksSchool.value ? { school_uuid: form.school_uuid || null } : {}),
      ...(photo.value ? { photo: photo.value } : {}),
    };
    const response = await apiRequest<{ data: User }>(person ? `/api/users/${person.uuid}` : '/api/users', person ? 'PUT' : 'POST', data);
    saved = response.data;
  });
  if (done && saved) emit('saved', saved);
};
</script>

<template>
  <AppForm :title="person ? `Edit ${person.name}` : `Add ${roleLabel(form.role).toLowerCase()}`" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <AppCombobox v-model="form.role" label="Account type" required :items="roles" :disabled="roles.length < 2" :error="errors.role" />
    <AppImageInput v-model="photo" label="Photo" :current="person?.photo_url" :width="512" :height="512" round :error="errors.photo" />
    <AppInput v-model="form.first_name" label="First name" required :maxlength="100" autocomplete="off" :error="errors.first_name" />
    <AppInput v-model="form.last_name" label="Last name" required :maxlength="100" autocomplete="off" :error="errors.last_name" />
    <AppInput v-model="form.middle_name" label="Middle name" :maxlength="100" autocomplete="off" :error="errors.middle_name" />
    <AppInput v-model="form.suffix" label="Suffix" :maxlength="10" placeholder="Jr., III" autocomplete="off" :error="errors.suffix" />
    <AppInput v-model="form.email" label="School email" required type="email" autocomplete="off" hint="The same as their Microsoft account." :error="errors.email" />

    <AppCombobox v-if="asksSchool" v-model="form.school_uuid" label="School" required :items="schools.map((school) => ({ value: school.uuid, label: school.name }))" :search="schools.length > 8" placeholder="Choose a school" :error="errors.school_uuid" />

    <template v-if="form.role === 'student'">
      <AppCombobox v-model="form.level" label="Program" required :items="LEVELS" :error="errors.level" />
      <AppCombobox v-if="years.length" v-model="form.year_level" :label="form.level === 'college' ? 'Year level' : 'Grade level'" required :items="years.map((year) => ({ value: year, label: form.level === 'college' ? `${['1st', '2nd', '3rd', '4th', '5th'][year - 1]} year` : `Grade ${year}` }))" :error="errors.year_level" />
    </template>

    <AppSwitch v-if="person" v-model="form.is_active" label="Active" hint="Turn this off and they can't log in anymore. Their work and grades are kept." class="sm:col-span-full" />
  </AppForm>
</template>
