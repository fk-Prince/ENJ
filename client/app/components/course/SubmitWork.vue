<script setup lang="ts">
import type { Activity } from '~/api/types';

/** For students: submit a file, or save it here to submit it later. */
const props = defineProps<{ item: Activity }>();
const emit = defineEmits<{ close: []; changed: [text?: string] }>();

const dialog = useTemplateRef('dialog');
const picker = ref<HTMLInputElement>();
const file = ref<File>();
const { saving, message, errors, submit } = useForm();
const choose = () => {
  file.value = picker.value?.files?.[0];
  message.value = '';
  errors.value = {};
};

const pressed = ref<'submit' | 'later'>();
const send = async (button: 'submit' | 'later') => {
  if (saving.value) return;
  pressed.value = button;
  if (!file.value) {
    message.value = '';
    errors.value = { file: 'Choose a file first.' };
  } else if (await submit(() => apiRequest(`/api/activities/${props.item.uuid}/submissions`, 'POST', { file: file.value, ...(button === 'later' ? { later: true } : {}) }))) {
    emit('changed', button === 'later' ? "Saved your file. It isn't submitted yet." : 'Submitted your work.');
    dialog.value?.requestClose();
    return;
  }
  if (!errors.value.file) return;
  await nextTick();
  picker.value?.focus();
};
const close = () => {
  // The page may be out of date when it didn't work, for example after submitting in another tab.
  if (message.value && !errors.value.file) emit('changed');
  emit('close');
};
</script>

<template>
  <AppDialog ref="dialog" :title="item.submission ? 'Submit another work' : 'Submit work'" :can-close="() => !saving" @close="close">
    <AppAlert :message="errors.file ? '' : message" class="mb-4" />
    <ul v-if="submitNotes(item).length" class="mb-5 space-y-1 text-sm text-app-muted">
      <li v-for="note in submitNotes(item)" :key="note">{{ note }}</li>
    </ul>
    <AppField label="File" required hint="PDF, Word, PowerPoint, Excel, pictures, audio, video or ZIP." :error="errors.file">
      <input ref="picker" type="file" required :disabled="saving" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.txt,.csv,.jpg,.jpeg,.png,.gif,.webp,.mp3,.m4a,.wav,.mp4,.mov,.webm,.zip" class="app-file mt-1.5 w-full" @change="choose" />
    </AppField>
    <p class="mt-5 text-sm text-app-muted">Submit later saves the file here. You can't submit anything else until you submit or remove it.</p>
    <template #buttons>
      <button type="button" class="app-button !px-6" :disabled="saving" @click="send('later')">{{ saving && pressed === 'later' ? 'Saving…' : 'Submit later' }}</button>
      <button type="button" class="pill-primary disabled:opacity-60" :disabled="saving" @click="send('submit')">{{ saving && pressed === 'submit' ? 'Submitting…' : 'Submit' }}</button>
    </template>
  </AppDialog>
</template>
