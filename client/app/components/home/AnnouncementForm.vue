<script setup lang="ts">
import type { Announcement } from '~/api/types';

const props = defineProps<{ announcement: Announcement | null }>();
const emit = defineEmits<{ close: []; saved: [] }>();

const old = props.announcement;
const form = reactive({ title: old?.title ?? '', body: old?.body ?? '' });
const { saving, message, errors, submit } = useForm();
const save = async () => {
  if (await submit(() => apiRequest(old ? `/api/announcements/${old.uuid}` : '/api/announcements', old ? 'PUT' : 'POST', form))) emit('saved');
};
</script>

<template>
  <AppForm :title="old ? 'Edit announcement' : 'Add announcement'" :button="old ? 'Save' : 'Post'" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <AppInput v-model="form.title" label="Title" required :maxlength="150" :error="errors.title" class="sm:col-span-full" />
    <AppInput v-model="form.body" label="Message" required :rows="8" :maxlength="10000" :error="errors.body" class="sm:col-span-full" />
  </AppForm>
</template>
