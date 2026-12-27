import type { Ref } from 'vue';

const WAIT_MS = 600;
const RETRY_MS = 5000;
/** After this someone should know that it isn't saved yet. */
const SLOW_MS = 10_000;

/** Browser only. Never two at once, also when a student leaves the quiz and comes back meanwhile. */
let running: Promise<void> | undefined;

/** Saves the answers of a quiz shortly after each change, and again when that didn't work. `changes` and `saved` are from useQuizAnswers. */
export const useQuizSave = (changes: Ref<number>, saved: Ref<number>, save: () => Promise<unknown>) => {
  const isFailing = ref(false);
  let timer: ReturnType<typeof setTimeout> | undefined;
  let slow: ReturnType<typeof setTimeout> | undefined;
  let isStopped = false;
  let isGone = false;
  const isSaved = () => saved.value >= changes.value;

  const saveOnce = async () => {
    const change = changes.value;
    if (!isGone) slow = setTimeout(() => { isFailing.value = !isStopped; }, SLOW_MS);
    try {
      await save();
      saved.value = Math.max(saved.value, change);
      isFailing.value = false;
    } catch {
      // Once the quiz is submitted it doesn't matter anymore.
      if (isStopped || isGone) return;
      isFailing.value = true;
      // A newer change has its own timer already.
      if (change === changes.value) timer = setTimeout(flush, RETRY_MS);
    } finally {
      clearTimeout(slow);
    }
  };
  /** Right away, if there is something to save. */
  const flush = async () => {
    clearTimeout(timer);
    while (running) await running;
    if (isStopped || isSaved()) return;
    running = saveOnce().finally(() => { running = undefined; });
    await running;
  };
  const plan = () => {
    clearTimeout(timer);
    if (!isStopped && !isGone) timer = setTimeout(flush, WAIT_MS);
  };
  onBeforeUnmount(() => {
    isGone = true;
    clearTimeout(slow);
    void flush();
  });

  return {
    isFailing,
    flush,
    /** After each change of an answer. */
    change: () => {
      changes.value++;
      plan();
    },
    /** While submitting, and after it. A save that is still running is ignored then. */
    stop: () => {
      isStopped = true;
      isFailing.value = false;
      clearTimeout(timer);
      clearTimeout(slow);
    },
    resume: () => {
      isStopped = false;
      if (!isSaved()) plan();
    },
  };
};
