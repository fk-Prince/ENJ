<script setup lang="ts">
import type { Activity } from '~/api/types';

/** For students: asks before the file they saved is submitted. */
const props = defineProps<{ item: Activity }>();
const emit = defineEmits<{ close: []; changed: [text?: string] }>();

const hasFailed = ref(false);
const send = async () => {
  hasFailed.value = true;
  await apiRequest(`/api/activities/${props.item.uuid}/draft/submit`, 'POST');
  hasFailed.value = false;
  emit('changed', 'Submitted your work.');
};
const close = () => {
  // The page may be out of date then, for example after submitting it in another tab.
  if (hasFailed.value) emit('changed');
  emit('close');
};
</script>

<template>
  <AppConfirm title="Submit your saved work?" button="Submit" safe :action="send" @close="close"><span class="break-words">"{{ item.draft?.file.name }}" will be submitted. {{ submitNotes(item).join(' ') }}</span></AppConfirm>
</template>
