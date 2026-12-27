<script setup lang="ts">
import type { Quiz, QuizQuestion } from '~/api/types';

/**
 * A matching quiz: the questions, a place for the answer beside each, and below them a box with all answers.
 * Drag an answer to its place. Or choose it and then the place, which also works with a keyboard.
 */
const props = defineProps<{ quiz: Quiz; /** Not submitted yet. */ canAnswer: boolean }>();
/** The position in the box, by the uuid of the question. The same text can be in the box twice. */
const chosen = defineModel<Record<string, number>>({ required: true });

const BOX = 'box';
const id = useId();
const root = ref<HTMLElement>();
/** Chosen by a click or key, and waiting for its place. */
const picked = ref<number>();
const news = ref('');

const box = computed(() => props.quiz.answers ?? []);
const placeOf = (answer: number) => props.quiz.questions.find((item) => chosen.value[item.uuid] === answer);
const left = computed(() => box.value.map((text, index) => ({ text, index })).filter((item) => !placeOf(item.index)));
const resultOf = (item: QuizQuestion) => props.quiz.result?.find((one) => one.question_uuid === item.uuid);
/** What is in the place of a question: for teachers and admins the right answer. */
const answerOf = (item: QuizQuestion) => (props.quiz.result ? resultOf(item)?.answer : item.answer ?? box.value[chosen.value[item.uuid] ?? -1]) ?? '';
const numberOf = (item: QuizQuestion) => props.quiz.questions.indexOf(item) + 1;

const takeOut = (item: QuizQuestion) => {
  news.value = `Took ${answerOf(item)} out of question ${numberOf(item)}.`;
  const { [item.uuid]: _, ...rest } = chosen.value;
  chosen.value = rest;
  picked.value = undefined;
};
/** An answer that comes from another question changes places with the one that is here. */
const put = (answer: number, item: QuizQuestion) => {
  const from = placeOf(answer);
  const { [item.uuid]: before, ...rest } = chosen.value;
  if (from) {
    if (before === undefined) delete rest[from.uuid];
    else rest[from.uuid] = before;
  }
  chosen.value = { ...rest, [item.uuid]: answer };
  picked.value = undefined;
  news.value = `Put ${box.value[answer]} in question ${numberOf(item)}.`;
};

const { dragged, over, start, isClick } = useDrag<number>((answer, place) => {
  // The time can be over while someone drags.
  if (!props.canAnswer) return;
  const target = props.quiz.questions.find((item) => item.uuid === place);
  const from = placeOf(answer);
  if (target) put(answer, target);
  else if (from) takeOut(from);
});
const press = (event: PointerEvent, answer?: number) => {
  if (props.canAnswer && answer !== undefined) start(event, answer);
};

/** With the keyboard, go on where the next step is. A mouse click has a `detail` of 1 or more. */
const focusNext = async (event: MouseEvent, selector: string) => {
  if (event.detail > 0) return;
  await nextTick();
  root.value?.querySelector<HTMLElement>(selector)?.focus();
};
const pick = (event: MouseEvent, answer: number) => {
  if (!isClick()) return;
  picked.value = picked.value === answer ? undefined : answer;
  news.value = picked.value === undefined ? `${box.value[answer]} is not selected anymore.` : `Selected ${box.value[answer]}. Now choose a question.`;
  if (picked.value !== undefined) void focusNext(event, '[data-empty=true]');
};
const choosePlace = (event: MouseEvent, item: QuizQuestion) => {
  if (!isClick()) return;
  const here = chosen.value[item.uuid];
  if (picked.value !== undefined && picked.value !== here) {
    put(picked.value, item);
    void focusNext(event, '[data-answer]');
  } else if (here !== undefined) pick(event, here);
  else news.value = 'Choose an answer first.';
};
const onTakeOut = (event: MouseEvent, item: QuizQuestion) => {
  takeOut(item);
  void focusNext(event, `[data-place="${item.uuid}"]`);
};
</script>

<template>
  <div ref="root" @keydown.esc="picked = undefined">
    <p v-if="canAnswer" :id="`${id}-help`" class="mb-4 text-pretty text-sm text-app-muted">Drag an answer to its question. You can also select an answer first, and then the place for it.</p>
    <ol class="space-y-5 sm:space-y-3">
      <li v-for="(item, index) in quiz.questions" :key="item.uuid" class="grid items-center gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(1.5rem,5rem)_minmax(0,1fr)] sm:gap-3">
        <p class="flex min-h-12 items-center whitespace-pre-line break-words rounded-3xl bg-app-raised px-5 py-3 font-medium"><span class="min-w-0">{{ index + 1 }}. {{ item.question }}</span></p>
        <span class="hidden border-t-2 border-dotted border-app-muted sm:block" aria-hidden="true" />

        <div v-if="canAnswer" :data-drop="item.uuid" class="flex min-h-12 items-stretch rounded-3xl border-2 motion-safe:transition-colors" :class="[answerOf(item) ? 'bg-app-card' : 'border-dashed', over === item.uuid ? 'border-primary-500 bg-app-raised' : picked !== undefined || dragged || answerOf(item) ? 'border-primary-500' : 'border-app-muted']">
          <button
            type="button"
            class="min-w-0 flex-1 scroll-mb-40 scroll-mt-16 select-none rounded-3xl px-5 py-2.5 text-left"
            :class="[answerOf(item) ? 'cursor-grab touch-none font-medium' : 'text-app-muted', picked !== undefined && picked === chosen[item.uuid] ? 'bg-primary-600 text-white' : '', dragged && dragged.item === chosen[item.uuid] ? 'opacity-40' : '']"
            :data-place="item.uuid"
            :data-empty="!answerOf(item)"
            :aria-label="`Question ${index + 1}, ${item.question}: ${answerOf(item) || 'empty'}`"
            :aria-pressed="answerOf(item) ? picked === chosen[item.uuid] : undefined"
            :aria-describedby="`${id}-help`"
            @pointerdown="press($event, chosen[item.uuid])"
            @click="choosePlace($event, item)"
          >
            <span class="break-words">{{ answerOf(item) || 'Put an answer here' }}</span>
          </button>
          <button v-if="answerOf(item)" type="button" class="app-icon-button self-center" :aria-label="`Take ${answerOf(item)} out of question ${index + 1}`" @click="onTakeOut($event, item)"><AppIcon name="close" class="!size-4" /></button>
        </div>
        <div v-else class="flex min-h-12 flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-3xl border-2 px-5 py-2.5" :class="!answerOf(item) && !resultOf(item) ? 'border-dashed border-app-line' : resultOf(item)?.is_correct === false ? 'border-app-danger' : 'border-primary-500'">
          <span class="min-w-0 break-words" :class="answerOf(item) ? 'font-medium' : 'text-app-muted'">{{ answerOf(item) || 'Empty' }}</span>
          <CourseQuizMark v-if="resultOf(item)" :result="resultOf(item)!" />
          <span v-if="resultOf(item)?.is_correct === false" class="w-full break-words text-sm">Right answer: <strong class="font-semibold">{{ resultOf(item)!.right_answer }}</strong></span>
        </div>
      </li>
    </ol>

    <!-- Stays on the screen while someone scrolls through the questions. On phones it is one row that moves sideways. -->
    <div v-if="canAnswer" :data-drop="BOX" role="group" :aria-labelledby="`${id}-box`" class="sticky bottom-2 z-10 mt-6 rounded-xl border-2 bg-app-bg p-3 motion-safe:transition-colors" :class="over === BOX ? 'border-primary-500' : 'border-app-line'">
      <h4 :id="`${id}-box`" class="px-1 text-sm font-semibold">Answers</h4>
      <div class="mt-2 flex min-h-12 items-center gap-2 overflow-x-auto p-1 sm:max-h-[35vh] sm:flex-wrap sm:overflow-y-auto">
        <button
          v-for="item in left"
          :key="item.index"
          type="button"
          class="min-h-11 max-w-[70vw] shrink-0 cursor-grab touch-pan-x select-none break-words rounded-3xl border-[1.5px] px-5 py-2 text-left text-sm font-medium motion-safe:transition-colors sm:max-w-full"
          :class="[picked === item.index ? 'border-primary-600 bg-primary-600 text-white' : 'border-app-line bg-app-card hover:border-primary-500', dragged?.item === item.index ? 'opacity-40' : '']"
          data-answer
          :aria-pressed="picked === item.index"
          :aria-describedby="`${id}-help`"
          @pointerdown="press($event, item.index)"
          @click="pick($event, item.index)"
        >
          {{ item.text }}
        </button>
        <p v-if="!left.length" class="px-1 text-sm text-app-muted">All answers are used.</p>
      </div>
    </div>
    <div v-else-if="quiz.extra_answers?.length" class="mt-6">
      <h4 class="text-sm font-semibold">Extra wrong answers</h4>
      <ul class="mt-2 flex flex-wrap gap-2"><li v-for="(text, index) in quiz.extra_answers" :key="index" class="max-w-full break-words rounded-3xl bg-app-raised px-4 py-2 text-sm">{{ text }}</li></ul>
    </div>

    <p class="sr-only" aria-live="polite">{{ news }}</p>
    <div v-if="dragged && canAnswer" class="pointer-events-none fixed left-0 top-0 z-50 max-w-[70vw] break-words rounded-3xl bg-primary-600 px-5 py-2.5 text-sm font-medium text-white shadow-[0_12px_32px_rgb(8_30_54/0.3)] sm:max-w-sm" :style="{ transform: `translate(${dragged.x}px, ${dragged.y}px) translate(-50%, -50%)` }" aria-hidden="true">{{ box[dragged.item] }}</div>
  </div>
</template>
