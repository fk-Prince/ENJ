<script setup lang="ts">
import type { Owed } from '~/utils/payments';

/** Miscellaneous and the exams or quarters of the semester: what is paid of each, and which one comes next. */
const props = defineProps<{ of: Owed }>();
const parts = computed(() => {
  const list = examsOf(props.of);
  // Before these comes the enrollment fee.
  const next = feeLeft(props.of) ? undefined : list.find(({ left }) => left);
  return list.map((part) => ({ ...part, isNext: part === next }));
});
</script>

<template>
  <ol v-if="parts.length" :aria-label="of.miscellaneous_fee ? 'Miscellaneous and exams' : 'Exams'" class="divide-y divide-app-line text-sm">
    <li v-for="part in parts" :key="part.label" class="flex items-start justify-between gap-4 py-2.5">
      <span class="flex items-center gap-2" :class="part.isNext ? 'font-semibold' : ''">{{ part.label }}<span v-if="part.isNext" class="rounded-full bg-secondary-100 px-2.5 py-0.5 text-xs font-medium text-secondary-800">Next</span></span>
      <span class="text-right tabular-nums">
        <span v-if="!part.left" class="flex items-center gap-1.5 text-app-muted"><AppIcon name="check" class="!size-4 text-app-link" />Paid</span>
        <template v-else>{{ peso(part.left) }} to pay<span v-if="part.paid" class="block text-app-muted">{{ peso(part.paid) }} paid</span></template>
      </span>
    </li>
  </ol>
</template>
