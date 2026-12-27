<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { Activity, Quiz, QuizAttempt, Submission } from '~/api/types';

/**
 * Students answer a quiz here, once, and see right away what was correct. Teachers and admins see the questions with the right answers.
 * With a time limit, a student starts it first. Their answers are saved while they work, and submitted when the time is over.
 */
const props = defineProps<{ item: Activity; quiz: Quiz; /** A student in a class where they can still work. */ canWork: boolean }>();
const emit = defineEmits<{ submitted: []; /** The page has old data. */ changed: [] }>();

type Started = QuizAttempt & { quiz: Quiz };
const RETRY_MS = 5000;
const url = `/api/activities/${props.item.uuid}/quiz`;
const isMatching = props.item.type === 'matching';
const { chosen, step, changes, saved, end } = useQuizAnswers(props.item);
/** Shows the result until the page has loaded it too. */
const sent = ref<Submission>();
const submission = computed(() => props.item.submission ?? sent.value);
/** Has the questions until the page has loaded them too. */
const started = shallowRef<Started>();
const current = computed(() => (props.quiz.questions.length ? props.quiz : started.value?.quiz ?? props.quiz));
const shown = computed<Quiz>(() => ({ ...current.value, result: props.quiz.result ?? sent.value?.quiz_result }));
const right = computed(() => shown.value.result?.filter((item) => item.is_correct).length ?? 0);

/** Only with a time limit, once they started. */
const attempt = computed(() => props.quiz.attempt ?? (props.quiz.questions.length ? undefined : started.value));
const isOver = ref(false);
const isRunning = computed(() => !!attempt.value && props.canWork && !shown.value.result && !isOver.value);
const isOpen = computed(() => props.canWork && !shown.value.result && !isClosed(props.item));
const mustStart = computed(() => isOpen.value && props.item.time_limit !== null && !attempt.value);

const total = computed(() => current.value.questions.length);
const canAnswer = computed(() => (attempt.value ? isRunning.value : isOpen.value && !mustStart.value));
const empty = computed(() => current.value.questions.filter((item) => chosen.value[item.uuid] === undefined).length);
const emptyText = computed(() => (empty.value === 0 ? '' : empty.value === 1 ? '1 question is still empty.' : `${empty.value} questions are still empty.`));

/** Multiple choice goes one question at a time. In a matching quiz all questions share the answers, so they stay together. */
const isStepped = computed(() => canAnswer.value && !isMatching);
const isLast = computed(() => !isStepped.value || step.value >= total.value - 1);
const root = ref<HTMLElement>();
const title = ref<HTMLElement>();
// Also when it was chosen in the list beside it.
watch(step, async () => {
  await nextTick();
  if (isStepped.value) root.value?.querySelector<HTMLElement>('[data-question]')?.focus();
});
// The teacher may have taken questions out in the meantime.
watch(total, (count) => {
  if (step.value >= count) step.value = Math.max(0, count - 1);
}, { immediate: true });

const isAsking = ref(false);
const score = ref<HTMLElement>();
const showScore = async () => {
  await nextTick();
  score.value?.focus();
};
const answers = () => answersToSend(current.value, isMatching, chosen.value);
const isConflict = (error: unknown) => error instanceof ApiError && error.status === 409;

let isGone = false;
let retry: ReturnType<typeof setTimeout> | undefined;
let syncAgain: ReturnType<typeof setTimeout> | undefined;
let sending: Promise<void> | undefined;
const sendOnce = async () => {
  sent.value = (await apiRequest<{ data: Submission }>(url, 'POST', { answers: answers() })).data;
  emit('submitted');
};
/** The student and the clock can both ask for it at the same moment. */
const send = () => (sending ??= sendOnce().finally(() => { sending = undefined; }));

const { isFailing, ...saver } = useQuizSave(changes, saved, async () => {
  try {
    const { data } = await apiRequest<{ data: Pick<QuizAttempt, 'ends_at' | 'seconds_left'> }>(`${url}/answers`, 'PUT', { answers: answers() });
    if (isRunning.value) timer.set(data.seconds_left);
  } catch (error) {
    if (!isConflict(error)) throw error;
    // The time is over for the server, or they submitted it in another window.
    if (isRunning.value && !sending) emit('changed');
  }
});
const choose = (value: Record<string, number>) => {
  if (!canAnswer.value) return;
  chosen.value = value;
  if (isRunning.value) saver.change();
};

const submitNow = async () => {
  saver.stop();
  try {
    await send();
  } catch (error) {
    if (isRunning.value) {
      saver.resume();
      if (isConflict(error)) emit('changed');
    }
    throw error;
  }
};
const close = async () => {
  isAsking.value = false;
  if (sent.value) await showScore();
};

/** Why it was submitted, when the student didn't do it. */
const note = ref('');
const problem = ref('');
const overText = ref<HTMLElement>();
const submitByForce = async () => {
  if (isGone || shown.value.result) return;
  if (!sending) note.value = 'Your time was over, so your answers were submitted.';
  try {
    await send();
  } catch (error) {
    if (isGone || shown.value.result) return;
    // The server submitted what was saved by itself, so only the page is old.
    const isOld = error instanceof ApiError && [403, 404, 409, 422].includes(error.status ?? 0);
    problem.value = isOld ? '' : errorText(error);
    if (isOld) emit('changed');
    retry = setTimeout(submitByForce, RETRY_MS);
    return;
  }
  await showScore();
};
const finish = async () => {
  if (!isRunning.value) return;
  isOver.value = true;
  isAsking.value = false;
  await nextTick();
  overText.value?.focus();
  await submitByForce();
};

const requestStart = async () => (await apiRequest<{ data: Started }>(`${url}/start`, 'POST')).data;
const restore = (from: QuizAttempt['answers']) => {
  const next = answersFromServer(current.value, from);
  if (JSON.stringify(answersToSend(current.value, isMatching, next)) !== JSON.stringify(answers())) chosen.value = next;
};
/** The data of the page can be older than what this browser knows. */
const restoreFirst = () => {
  if (attempt.value && isRunning.value && !changes.value && !Object.keys(chosen.value).length) restore(attempt.value.answers);
};
restoreFirst();

/** Asks the server how much time is left, and for answers from another window. */
const sync = async () => {
  clearTimeout(syncAgain);
  if (!isRunning.value) return;
  const before = changes.value;
  const wasSaved = saved.value >= before;
  try {
    const data = await requestStart();
    if (!isRunning.value) return;
    timer.set(data.seconds_left);
    if (wasSaved && changes.value === before) restore(data.answers);
  } catch (error) {
    if (isGone || !isRunning.value || sending) return;
    if (isConflict(error)) {
      note.value = errorText(error);
      emit('changed');
    } else if (error instanceof ApiError && error.status === undefined) {
      // A computer that just woke up needs a moment to connect.
      clearTimeout(syncAgain);
      syncAgain = setTimeout(sync, RETRY_MS);
    }
  }
};
const { left, ...timer } = useQuizTimer(end, props.quiz.attempt?.seconds_left ?? 0, { end: finish, wake: sync });

const start = async () => {
  try {
    started.value = await requestStart();
  } catch (error) {
    if (isConflict(error)) emit('changed');
    throw error;
  }
  restore(started.value.answers);
  timer.set(started.value.seconds_left);
  emit('changed');
  await nextTick();
  (root.value?.querySelector<HTMLElement>('[data-question]') ?? title.value)?.focus();
};

// The page has loaded it again.
watch(() => props.quiz.attempt, (now) => {
  if (!now || !isRunning.value) return;
  restoreFirst();
  timer.set(now.seconds_left);
});
watch(isRunning, (running) => {
  if (running) return;
  timer.stop();
  saver.stop();
  clearTimeout(syncAgain);
}, { flush: 'sync' });
// Once the page has the result, nothing is left to choose.
watch(() => props.quiz.result, async (result) => {
  if (!result) return;
  chosen.value = {};
  step.value = 0;
  if (!attempt.value && !isOver.value && props.item.time_limit === null) return;
  // With a time limit, the server or another window may have submitted it.
  clearTimeout(retry);
  if (sent.value) return;
  isAsking.value = false;
  if (isOver.value) await showScore();
});

const onVisible = () => {
  if (!isRunning.value) return;
  void (document.hidden ? saver.flush() : sync());
};
onMounted(() => {
  document.addEventListener('visibilitychange', onVisible);
  if (!isRunning.value || !attempt.value) return;
  saver.resume();
  timer.start(attempt.value.seconds_left);
  void sync();
});
onBeforeUnmount(() => {
  isGone = true;
  document.removeEventListener('visibilitychange', onVisible);
  clearTimeout(retry);
  clearTimeout(syncAgain);
});
</script>

<template>
  <section ref="root" aria-labelledby="quiz-title" class="app-card">
    <div v-if="shown.result && submission" ref="score" tabindex="-1" class="mb-5 rounded-lg focus-visible:outline-none">
      <h3 id="quiz-title" class="text-lg font-semibold">Score: {{ submission.score }} of {{ item.max_score }}</h3>
      <p class="mt-1 text-app-muted">{{ right }} of {{ total }} {{ total === 1 ? 'question' : 'questions' }} correct</p>
      <p v-if="note" class="mt-1 text-app-muted">{{ note }}</p>
    </div>
    <template v-else>
      <div class="mb-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <h3 id="quiz-title" ref="title" tabindex="-1" class="scroll-mt-16 font-semibold focus-visible:outline-none">{{ mustStart ? 'Before you start' : isStepped ? `Question ${step + 1} of ${total}` : 'Questions' }}</h3>
        <CourseQuizTimer v-if="isRunning" :left="left" :is-failing="isFailing" />
      </div>
      <div v-if="isOver" ref="overText" tabindex="-1" class="mb-4 scroll-mt-4 focus-visible:outline-none">
        <p class="font-medium">Time is over. Submitting your answers…</p>
        <p role="status" class="text-sm text-app-danger">{{ problem && `${problem} Trying again. The answers that were saved are submitted in any case.` }}</p>
      </div>
      <p v-else-if="canWork && !canAnswer && !mustStart" class="mb-4 text-app-muted">The due date is over, and late work is not accepted.</p>
      <p v-else-if="!canWork && !total && quiz.questions_count" class="text-app-muted">You didn't start this quiz.</p>
    </template>

    <CourseQuizStart v-if="mustStart" :item="item" :quiz="quiz" :action="start" />
    <CourseQuizMatching v-else-if="item.type === 'matching'" :model-value="chosen" :quiz="shown" :can-answer="canAnswer" @update:model-value="choose" />
    <CourseQuizChoices v-else :model-value="chosen" :quiz="shown" :can-answer="canAnswer" :only="isStepped ? step : undefined" @update:model-value="choose" />

    <div v-if="canAnswer" class="mt-6 flex flex-wrap items-center justify-end gap-x-5 gap-y-3">
      <p v-if="isLast" class="text-sm text-app-muted">{{ emptyText || 'All questions have an answer.' }}</p>
      <div class="flex gap-3 max-sm:w-full max-sm:[&>*]:flex-1">
        <button v-if="isStepped && step > 0" type="button" class="app-button !px-6" @click="step--">Previous</button>
        <button v-if="isLast" type="button" class="pill-primary" @click="isAsking = true">Submit answers</button>
        <button v-else type="button" class="pill-primary" @click="step++">Next</button>
      </div>
    </div>
    <AppConfirm v-if="isAsking" title="Submit your answers?" button="Submit answers" safe :action="submitNow" @close="close">{{ emptyText }} You can submit this quiz only once, and you see your score right after.</AppConfirm>
  </section>
</template>
