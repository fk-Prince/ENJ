<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { Course, StoredFile } from '~/api/types';

/** Shares new files on a shelf, or changes the name and course of one that is shared already. */
const props = defineProps<{ file: StoredFile | null; shelf: string }>();
const emit = defineEmits<{ close: []; saved: [text: string] }>();

const file = props.file;
const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
const { data: courses } = useApi<Course[]>('/api/courses');
const form = reactive({ name: file?.name ?? '', course_uuid: file?.course?.uuid ?? '' });
const uploads = ref<File[]>([]);
const { saving, message, errors, submit } = useForm();

const choose = (event: Event) => {
  uploads.value = [...((event.target as HTMLInputElement).files ?? [])];
};
const save = async () => {
  const course_uuid = form.course_uuid || null;
  let shared = 0;
  const done = await submit(async () => {
    if (file) return apiRequest(`/api/shared-files/${file.uuid}`, 'PUT', { name: form.name, course_uuid });
    if (!uploads.value.length) throw new ApiError('Choose a file first.');
    for (const upload of [...uploads.value]) {
      await apiRequest('/api/shared-files', 'POST', { file: upload, shelf: props.shelf, course_uuid });
      uploads.value = uploads.value.filter((item) => item !== upload);
      shared++;
    }
  });
  if (done) emit('saved', file ? `Saved ${form.name}.` : `Shared ${fileCount(shared)}.`);
};
</script>

<template>
  <AppForm :title="file ? 'Edit file' : 'Share files'" :button="file ? 'Save' : 'Share'" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <AppInput v-if="file" v-model="form.name" label="File name" required :maxlength="200" :error="errors.name" />
    <AppField v-else label="Files" required :error="errors.file" hint="Documents, pictures, audio, video or zip, up to 35 MB each.">
      <input type="file" multiple class="mt-1.5 block w-full app-file" @change="choose" />
    </AppField>
    <AppCombobox v-model="form.course_uuid" label="Who can see it" search :placeholder="isAdmin ? 'Everyone' : 'Choose a course'" :items="[...(isAdmin ? [{ value: '', label: 'Everyone' }] : []), ...(courses ?? []).map((course) => ({ value: course.uuid, label: `Only ${course.title}`, detail: course.code }))]" :error="errors.course_uuid" />
  </AppForm>
</template>
