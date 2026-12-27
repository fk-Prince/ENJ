<script setup lang="ts">
import type { QuizQuestion, QuizResult } from '~/api/types';

/** For teachers and admins: what one student answered in a quiz. */
const props = defineProps<{ questions: QuizQuestion[]; result: QuizResult[] }>();
const rows = computed(() => props.result.map((item) => ({ ...item, question: props.questions.find((one) => one.uuid === item.question_uuid)?.question })));
const right = computed(() => props.result.filter((item) => item.is_correct).length);
</script>

<template>
  <details class="group pb-4 text-sm">
    <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-2 font-medium text-app-link [&::-webkit-details-marker]:hidden">Answers, {{ right }} of {{ result.length }} correct<AppIcon name="down" class="!size-3.5 group-open:rotate-180 motion-safe:transition-transform" /></summary>
    <ol class="divide-y divide-app-line">
      <li v-for="(item, index) in rows" :key="item.question_uuid" class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 py-3">
        <div class="min-w-0 flex-1 basis-48 break-words">
          <p class="whitespace-pre-line text-app-muted">{{ index + 1 }}. {{ item.question }}</p>
          <p v-if="item.answer !== null" class="mt-1 font-medium">{{ item.answer }}</p>
          <p v-if="!item.is_correct" class="mt-1">Right answer: <strong class="font-semibold">{{ item.right_answer }}</strong></p>
        </div>
        <CourseQuizMark :result="item" />
      </li>
    </ol>
  </details>
</template>
