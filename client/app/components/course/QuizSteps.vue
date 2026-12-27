<script setup lang="ts">
import type { Activity, Quiz } from '~/api/types';

/** Beside a multiple choice quiz: every question, with a full circle once it has an answer. */
const props = defineProps<{ item: Activity; quiz: Quiz }>();
const { chosen, step } = useQuizAnswers(props.item);
const rows = computed(() => props.quiz.questions.map(({ uuid }) => ({ uuid, isAnswered: chosen.value[uuid] !== undefined })));

/** The question itself may be out of sight on a phone. */
const open = (index: number) => {
  if (index === step.value) document.querySelector<HTMLElement>('[data-question]')?.focus();
  step.value = index;
};
// Keeps the open question in sight in a long list, without moving the page.
const list = ref<HTMLElement>();
watch(step, (index) => {
  const row = list.value?.children[index];
  if (!list.value || !row) return;
  const [box, own] = [list.value.getBoundingClientRect(), row.getBoundingClientRect()];
  if (own.top < box.top) list.value.scrollTop -= box.top - own.top;
  else if (own.bottom > box.bottom) list.value.scrollTop += own.bottom - box.bottom;
});
</script>

<template>
  <nav aria-labelledby="quiz-steps" class="app-card">
    <h2 id="quiz-steps" class="font-semibold">Questions</h2>
    <ol ref="list" class="-mx-2 mt-2 max-h-80 overflow-y-auto">
      <li v-for="(row, index) in rows" :key="row.uuid">
        <button type="button" class="flex min-h-11 w-full items-center gap-3 rounded-lg px-2 text-left text-sm transition-colors hover:bg-app-raised focus-visible:-outline-offset-4" :class="[index === step ? 'bg-app-raised' : '', row.isAnswered ? 'font-medium' : 'text-app-muted']" :aria-current="index === step ? 'step' : undefined" @click="open(index)">
          <span class="size-3.5 shrink-0 rounded-full border-2" :class="row.isAnswered ? 'border-primary-500 bg-primary-500' : 'border-current'" aria-hidden="true" />
          Question {{ index + 1 }}<span class="sr-only">, {{ row.isAnswered ? 'answered' : 'not answered yet' }}</span>
        </button>
      </li>
    </ol>
  </nav>
</template>
