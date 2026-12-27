<script setup lang="ts">
import type { QuizResult } from '~/api/types';

/** Whether an answer was right, with an icon and a word. */
defineProps<{ result: QuizResult }>();
</script>

<template>
  <span class="inline-flex shrink-0 items-center gap-1.5 text-sm font-medium" :class="result.is_correct ? 'text-app-link' : 'text-app-danger'"><AppIcon :name="result.is_correct ? 'check' : 'close'" class="!size-4" />{{ result.is_correct ? 'Correct' : result.answer === null ? 'Not answered' : 'Incorrect' }}</span>
</template>
