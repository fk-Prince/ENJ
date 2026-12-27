<script setup lang="ts">
import type { TermEnrollment } from '~/api/types';

/** The last step: everything that was filled in, before it is submitted. */
defineProps<{ enrollment: TermEnrollment; /** What the server found when submitting, by the id of the step. */ problems?: Record<string, string> }>();
defineEmits<{ edit: [step: number] }>();
</script>

<template>
  <EnrollmentSummary :enrollment="enrollment" :problems="problems" editable @edit="$emit('edit', $event)" />
</template>
