<script setup lang="ts">
import type { Term } from '~/api/types';

const props = defineProps<{ term: Term | null }>();
const emit = defineEmits<{ close: []; saved: [name: string] }>();

const old = props.term;
const form = reactive({ name: old?.name ?? '', starts_on: old?.starts_on ?? '', ends_on: old?.ends_on ?? '', is_open: old?.is_open ?? true });
const { saving, message, errors, submit } = useForm();
const save = async () => {
  if (await submit(() => apiRequest(old ? `/api/terms/${old.uuid}` : '/api/terms', old ? 'PUT' : 'POST', form))) emit('saved', form.name);
};
</script>

<template>
  <AppForm :title="old ? 'Edit term' : 'Add term'" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <AppInput v-model="form.name" label="Name" required :maxlength="50" placeholder="1st semester 2026-2027" autocomplete="off" :error="errors.name" class="sm:col-span-full" />
    <AppInput v-model="form.starts_on" label="First day" required type="date" :error="errors.starts_on" />
    <AppInput v-model="form.ends_on" label="Last day" required type="date" :min="form.starts_on || undefined" :error="errors.ends_on" />
  </AppForm>
</template>
