<script setup lang="ts">
import type { Quiz, QuizQuestion } from '~/api/types';

/** A multiple choice quiz: a bar with the question, and a bar for each choice. */
const props = defineProps<{ quiz: Quiz; /** Not submitted yet. */ canAnswer: boolean; /** Shows just this question, from 0. */ only?: number }>();
/** Which choice, by the uuid of the question. */
const chosen = defineModel<Record<string, number>>({ required: true });
const id = useId();
const shown = computed(() => props.quiz.questions.map((item, number) => ({ item, number })).filter(({ number }) => props.only === undefined || number === props.only));

const resultOf = (item: QuizQuestion) => props.quiz.result?.find((one) => one.question_uuid === item.uuid);
const isChosen = (item: QuizQuestion, text: string, index: number) => (props.quiz.result ? resultOf(item)?.answer === text : chosen.value[item.uuid] === index);
const isRight = (item: QuizQuestion, text: string, index: number) => (props.quiz.result ? resultOf(item)?.right_answer === text : item.right === index);
/** What stands behind a choice once the right one is known. */
const note = (item: QuizQuestion, text: string, index: number) => {
  if (isRight(item, text, index)) return isChosen(item, text, index) ? 'Your answer, correct' : 'Right answer';
  return props.quiz.result && isChosen(item, text, index) ? 'Your answer, incorrect' : '';
};
const colors = (item: QuizQuestion, text: string, index: number) => {
  if (isRight(item, text, index)) return 'border-primary-500';
  if (isChosen(item, text, index)) return props.quiz.result ? 'border-app-danger' : 'border-primary-500 bg-app-raised';
  return 'border-app-line';
};
</script>

<template>
  <ol class="space-y-8">
    <li v-for="{ item, number } in shown" :key="item.uuid">
      <div role="radiogroup" :aria-labelledby="`${id}-${number}`" class="space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-lg bg-app-raised px-4 py-4">
          <p :id="`${id}-${number}`" data-question tabindex="-1" class="scroll-mt-16 focus-visible:outline-none min-w-0 flex-1 basis-48 whitespace-pre-line break-words font-semibold">{{ number + 1 }}. {{ item.question }}</p>
          <CourseQuizMark v-if="resultOf(item)" :result="resultOf(item)!" />
        </div>
        <label v-for="(text, index) in item.choices" :key="text" class="flex min-h-14 items-center gap-3 rounded-lg border-[1.5px] px-4 py-3 motion-safe:transition-colors" :class="[colors(item, text, index), canAnswer ? 'cursor-pointer hover:bg-app-raised' : '']">
          <input type="radio" class="size-5 shrink-0 accent-primary-500" :class="canAnswer ? 'cursor-pointer' : ''" :name="`${id}-${item.uuid}`" :checked="isChosen(item, text, index)" :disabled="!canAnswer" @change="chosen = { ...chosen, [item.uuid]: index }" />
          <span class="w-4 shrink-0 text-center font-semibold">{{ choiceLetter(index) }}</span>
          <span class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <span class="min-w-0 break-words">{{ text }}</span>
            <span v-if="note(item, text, index)" class="flex items-center gap-1.5 text-sm font-medium" :class="isRight(item, text, index) ? 'text-app-link' : 'text-app-danger'"><AppIcon :name="isRight(item, text, index) ? 'check' : 'close'" class="!size-4" />{{ note(item, text, index) }}</span>
          </span>
        </label>
      </div>
    </li>
  </ol>
</template>
