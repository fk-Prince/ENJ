<script setup lang="ts">
import type { Activity, Submission } from '~/api/types';

/** For students: everything they submitted for a section, the newest first. */
defineProps<{ item: Activity; submission: Submission }>();
defineEmits<{ close: [] }>();
const dialog = useTemplateRef('dialog');
</script>

<template>
  <AppDialog ref="dialog" :title="submission.earlier.length ? 'Your submissions' : 'Your submission'" @close="$emit('close')">
    <ul class="-my-4 divide-y divide-app-line">
      <CourseSubmissionRow :item="submission" :activity="item" is-newest />
      <CourseSubmissionRow v-for="earlier in submission.earlier" :key="earlier.number" :item="earlier" :activity="item" />
    </ul>
    <template #buttons>
      <button type="button" class="app-button !px-6" @click="dialog?.requestClose()">Close</button>
    </template>
  </AppDialog>
</template>
