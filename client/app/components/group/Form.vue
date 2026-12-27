<script setup lang="ts">
import type { Group, Person } from '~/api/types';

const props = defineProps<{ group: Group | null }>();
const emit = defineEmits<{ close: []; saved: [] }>();

const group = props.group;
const form = reactive({ name: group?.name ?? '', description: group?.description ?? '', is_active: group?.is_active ?? true, school_uuid: group?.school?.uuid ?? null });
const members = ref<Person[]>([]);
const ready = ref(!group);
const user = useUser();
/** Only super admins make groups for all schools. */
const canChooseAll = computed(() => user.value?.role === 'super_admin');
const { schools, hasMany } = useSchools();
const schoolItems = computed(() => [...(canChooseAll.value ? [{ value: null, label: 'All schools' }] : []), ...schools.value.map((school) => ({ value: school.uuid, label: school.name }))]);
const { saving, message, errors, submit } = useForm();

onMounted(async () => {
  if (!group) return;
  try {
    members.value = (await apiRequest<{ data: Group }>(`/api/groups/${group.uuid}`)).data.members ?? [];
    ready.value = true;
  } catch (error) {
    message.value = errorText(error);
  }
});

const save = async () => {
  const { school_uuid, ...rest } = form;
  const done = await submit(() =>
    apiRequest(group ? `/api/groups/${group.uuid}` : '/api/groups', group ? 'PUT' : 'POST', {
      ...rest,
      ...(hasMany.value ? { school_uuid } : {}),
      member_uuids: members.value.map((person) => person.uuid),
    }),
  );
  if (done) emit('saved');
};
</script>

<template>
  <AppForm :title="group ? 'Edit group' : 'Add group'" :saving="saving || !ready" :message="message" @close="$emit('close')" @save="save">
    <div class="space-y-5">
      <AppInput v-model="form.name" label="Group name" required :maxlength="100" :error="errors.name" />
      <AppCombobox v-if="hasMany" v-model="form.school_uuid" label="School" :required="!canChooseAll" placeholder="Choose a school" :items="schoolItems" :search="schools.length > 8" :error="errors.school_uuid" />
      <AppInput v-model="form.description" label="Description" :rows="4" :maxlength="500" :error="errors.description" />
    </div>
    <PeoplePicker v-model="members" label="Members" />
    <AppSwitch v-if="group" v-model="form.is_active" label="Active" hint="Turn this off to hide the group from its members." class="sm:col-span-full" />
  </AppForm>
</template>
