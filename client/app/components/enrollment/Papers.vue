<script setup lang="ts">
import type { TermEnrollment } from '~/api/types';

/** Adds the papers that came later, also after the student is enrolled. */
defineProps<{ enrollment: TermEnrollment }>();
const emit = defineEmits<{ close: []; saved: [enrollment: TermEnrollment] }>();

const rows = useTemplateRef<{ save: () => Promise<TermEnrollment>; isChanged: boolean }>('rows');
const { saving, message, errors, submit } = useForm();
const save = async () => {
  if (!rows.value?.isChanged) {
    emit('close');
    return;
  }
  let saved: TermEnrollment | undefined;
  await submit(async () => { saved = await rows.value!.save(); });
  if (!saved) return;
  useToast().success('Saved the documents.');
  emit('saved', saved);
};
</script>

<template>
  <AppForm title="Documents" button="Save" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <div class="min-w-0 sm:col-span-full" :inert="saving"><EnrollmentFormDocumentRows ref="rows" :enrollment="enrollment" :errors="errors" /></div>
  </AppForm>
</template>
