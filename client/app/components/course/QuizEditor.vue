<script setup lang="ts">
/** The questions of a quiz in the form for a section, with the right answer of each. */
const props = defineProps<{ isMatching: boolean }>();
const rows = defineModel<QuizRow[]>('rows', { required: true });
/** Wrong answers that are in the box of a matching quiz too. */
const extra = defineModel<{ text: string }[]>('extra', { required: true });
/** From the API, like "questions.0.answer". */
const errors = defineModel<Record<string, string>>('errors', { required: true });

const MAX_QUESTIONS = 50;
const MAX_EXTRA = 20;
const id = useId();
const root = ref<HTMLElement>();

const focusLast = async (selector: string) => {
  await nextTick();
  [...(root.value?.querySelectorAll<HTMLElement>(selector) ?? [])].at(-1)?.focus();
};
const addQuestion = () => {
  rows.value.push(newQuizRow());
  void focusLast('textarea');
};
const addExtra = () => {
  extra.value.push({ text: '' });
  void focusLast('[data-extra] input');
};
/** The errors belong to the old order, and the form has to know that something changed. */
const removed = () => {
  errors.value = {};
  root.value?.dispatchEvent(new Event('input', { bubbles: true }));
};
const removeQuestion = (index: number) => {
  rows.value.splice(index, 1);
  removed();
};
const removeExtra = (index: number) => {
  extra.value.splice(index, 1);
  removed();
};
const removeChoice = (row: QuizRow, index: number) => {
  row.choices.splice(index, 1);
  if (row.right === index) row.right = null;
  else if (row.right !== null && row.right > index) row.right--;
  removed();
};
</script>

<template>
  <section ref="root" :aria-labelledby="`${id}-title`" class="border-t border-app-line pt-5">
    <h3 :id="`${id}-title`" class="text-sm font-semibold">Questions</h3>
    <p class="mt-1 text-pretty text-[0.8125rem] text-app-muted">{{ isMatching ? 'Students see all right answers together in a box, and drag each one to its question.' : 'Write the choices and mark the right one with the circle beside it.' }}</p>
    <p v-if="errors.questions" class="mt-2 text-xs text-app-danger">{{ errors.questions }}</p>

    <ol class="mt-2 divide-y divide-app-line">
      <li v-for="(row, index) in rows" :key="row.key" class="py-4">
        <div class="flex items-start gap-2">
          <div class="grid min-w-0 flex-1 gap-x-5 gap-y-4" :class="isMatching ? 'sm:grid-cols-2' : ''">
            <AppInput v-model="row.question" :label="`Question ${index + 1}`" required :rows="2" :maxlength="500" :error="errors[`questions.${index}.question`]" />
            <AppInput v-if="isMatching" v-model="row.answer" label="Right answer" required :maxlength="200" :error="errors[`questions.${index}.answer`]" />
          </div>
          <button type="button" class="app-icon-button mt-[1.625rem] !size-10 disabled:cursor-not-allowed disabled:opacity-40" :disabled="rows.length === 1" :aria-label="`Remove question ${index + 1}`" @click="removeQuestion(index)"><AppIcon name="trash" class="!size-4" /></button>
        </div>
        <div v-if="!isMatching" role="radiogroup" :aria-label="`Right answer of question ${index + 1}`" class="mt-4">
          <div class="grid gap-x-5 gap-y-3 sm:grid-cols-2">
            <div v-for="(choice, place) in row.choices" :key="place" class="flex items-start gap-1">
              <label class="mt-[1.625rem] grid size-10 shrink-0 cursor-pointer place-items-center"><input v-model="row.right" type="radio" class="size-5 cursor-pointer accent-primary-500" :name="`${id}-${row.key}`" :value="place" :aria-label="`${choiceLetter(place)} is the right answer`" :aria-invalid="!!errors[`questions.${index}.right`] && row.right === null" /></label>
              <AppInput v-model="choice.text" :label="`Choice ${choiceLetter(place)}`" required :maxlength="200" :error="errors[`questions.${index}.choices.${place}`]" class="min-w-0 flex-1" />
              <button type="button" class="app-icon-button mt-[1.625rem] !size-10 disabled:cursor-not-allowed disabled:opacity-40" :disabled="row.choices.length <= MIN_CHOICES" :aria-label="`Remove choice ${choiceLetter(place)} of question ${index + 1}`" @click="removeChoice(row, place)"><AppIcon name="close" class="!size-4" /></button>
            </div>
          </div>
          <p v-if="errors[`questions.${index}.right`] && row.right === null" class="mt-2 text-xs text-app-danger">{{ errors[`questions.${index}.right`] }}</p>
          <button v-if="row.choices.length < MAX_CHOICES" type="button" class="mt-2 inline-flex min-h-11 items-center gap-2 text-[0.8125rem] font-medium text-app-link" :aria-label="`Add choice to question ${index + 1}`" @click="row.choices.push({ text: '' })"><AppIcon name="plus" class="!size-4" />Add choice</button>
        </div>
      </li>
    </ol>
    <button v-if="rows.length < MAX_QUESTIONS" type="button" class="app-button gap-2 !text-[0.8125rem]" @click="addQuestion"><AppIcon name="plus" class="!size-4" />Add question</button>

    <div v-if="isMatching" class="mt-6 border-t border-app-line pt-5">
      <h3 class="text-sm font-semibold">Extra wrong answers</h3>
      <p class="mt-1 text-pretty text-[0.8125rem] text-app-muted">They are in the box too, so students can't find the last answer by what is left over.</p>
      <p v-if="errors.extra_answers" class="mt-2 text-xs text-app-danger">{{ errors.extra_answers }}</p>
      <ul v-if="extra.length" class="mt-4 grid gap-x-5 gap-y-3 sm:grid-cols-2">
        <li v-for="(item, index) in extra" :key="index" class="flex items-start gap-1" data-extra>
          <AppInput v-model="item.text" :label="`Wrong answer ${index + 1}`" :maxlength="200" :error="errors[`extra_answers.${index}`]" class="min-w-0 flex-1" />
          <button type="button" class="app-icon-button mt-[1.625rem] !size-10" :aria-label="`Remove wrong answer ${index + 1}`" @click="removeExtra(index)"><AppIcon name="close" class="!size-4" /></button>
        </li>
      </ul>
      <button v-if="extra.length < MAX_EXTRA" type="button" class="app-button mt-4 gap-2 !text-[0.8125rem]" @click="addExtra"><AppIcon name="plus" class="!size-4" />Add wrong answer</button>
    </div>
  </section>
</template>
