<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { PortfolioItem, StoredFile } from '~/api/types';

/** Adds a file from the locker or from the device. Afterwards only the note can change. */
const props = defineProps<{ item: PortfolioItem | null }>();
const emit = defineEmits<{ close: []; saved: [] }>();

const NEW_FILE = '';
const { data: locker } = useApi<StoredFile[]>('/api/files?shelf=locker');
const choices = computed(() => [{ value: NEW_FILE, label: 'A file from this device' }, ...(locker.value ?? []).map((file) => ({ value: file.uuid, label: file.name, detail: 'From your locker' }))]);
const source = ref(NEW_FILE);
const file = ref<File>();
const note = ref(props.item?.note ?? '');
const { saving, message, errors, submit } = useForm();

const save = async () => {
  const done = await submit(() => {
    if (props.item) return apiRequest(`/api/portfolio/${props.item.uuid}`, 'PUT', { note: note.value });
    if (!source.value && !file.value) throw new ApiError('Choose a file.', { status: 422, errors: { file: ['Choose a file.'] } });
    return apiRequest('/api/portfolio', 'POST', { note: note.value, ...(source.value ? { file_uuid: source.value } : { file: file.value }) });
  });
  if (done) emit('saved');
};
const choose = (event: Event) => {
  file.value = (event.target as HTMLInputElement).files?.[0];
};
</script>

<template>
  <AppForm :title="item ? `Note for ${item.file.name}` : 'Add work to your portfolio'" :button="item ? 'Save' : 'Add'" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <template v-if="!item">
      <AppCombobox v-model="source" label="From" required search :items="choices" :error="errors.file_uuid" />
      <AppField v-if="!source" label="File" required :error="errors.file"><input type="file" class="app-file mt-1.5 w-full" @change="choose" /></AppField>
    </template>
    <AppInput v-model="note" label="Note" :rows="4" :maxlength="500" placeholder="What it is and what you learned" :error="errors.note" class="sm:col-span-full" />
  </AppForm>
</template>
