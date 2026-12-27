<script setup lang="ts">
import type { Profile, User } from '~/api/types';

const props = defineProps<{ profile: Profile }>();
const emit = defineEmits<{ close: []; saved: [] }>();

const RELATIONSHIPS = [{ value: 'mother', label: 'Mother' }, { value: 'father', label: 'Father' }, { value: 'guardian', label: 'Guardian' }];
const form = reactive({ guardian_uuid: '', relationship: 'mother' });
const { saving, message, errors, submit } = useForm();

const { items, find } = usePeopleSearch<User>(
  async (search) => (await userPage({ role: 'parent', search })).data,
  () => form.guardian_uuid,
);
const save = async () => {
  if (await submit(() => apiRequest(`/api/users/${props.profile.uuid}/guardians`, 'POST', { ...form, guardian_uuid: form.guardian_uuid || null }))) emit('saved');
};
</script>

<template>
  <AppForm :title="`Add a parent of ${profile.first_name}`" button="Add parent" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <AppCombobox v-model="form.guardian_uuid" label="Parent" required search remote :items="items" placeholder="Choose a parent" hint="Not in the list? Add their account first." :error="errors.guardian_uuid" @find="find" />
    <AppCombobox v-model="form.relationship" label="Relationship" required :items="RELATIONSHIPS" :error="errors.relationship" />
  </AppForm>
</template>
