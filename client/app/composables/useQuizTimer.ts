import type { Ref } from 'vue';

/** A smaller difference is only the way to the server and back. Without this the clock would jump with each answer. */
const SMALL_MS = 2000;

/**
 * Counts down to the end of a quiz, with a clock that doesn't change when someone sets the time of the computer.
 * `onWake` is for a computer that slept: some browsers stop that clock meanwhile.
 */
export const useQuizTimer = (end: Ref<number>, secondsLeft: number, on: { end: () => void; wake: () => void }) => {
  /** Whole seconds. */
  const left = ref(secondsLeft);
  let timer: ReturnType<typeof setTimeout> | undefined;
  let isGone = false;
  /** Between the two clocks. It only changes when one of them stopped or was set. */
  let gap = 0;
  const gapNow = () => Date.now() - performance.now();

  const tick = () => {
    clearTimeout(timer);
    const ms = Math.max(0, end.value - performance.now());
    left.value = Math.ceil(ms / 1000);
    if (ms === 0) return on.end();
    timer = setTimeout(tick, ms % 1000 || 1000);
    if (Math.abs(gapNow() - gap) > SMALL_MS) {
      gap = gapNow();
      on.wake();
    }
  };
  /** What the server says now. */
  const set = (seconds: number) => {
    const next = performance.now() + seconds * 1000;
    if (!end.value || Math.abs(next - end.value) > SMALL_MS) end.value = next;
    if (isGone) return;
    gap = gapNow();
    tick();
  };
  const stop = () => clearTimeout(timer);
  onBeforeUnmount(() => {
    isGone = true;
    stop();
  });

  return {
    left,
    set,
    stop,
    /** With what the page knows. That can be old, unless this browser counted before. */
    start: (seconds: number) => {
      if (!end.value) return set(seconds);
      gap = gapNow();
      tick();
    },
  };
};
