const DURATION = 450;
const easeOut = (time: number) => 1 - (1 - time) ** 4;

/** Sideways slider: put `slider` as the ref of the scrolling list and call `measure` on its scroll event. */
export const useSlider = () => {
  const slider = ref<HTMLElement>();
  const atStart = ref(true);
  const atEnd = ref(false);
  /** The item at the left edge, counted from 0. */
  const current = ref(0);

  let frame = 0;
  // Where a running slide will stop, so quick clicks add up instead of getting lost.
  let goal: number | undefined;

  /** Distance from one item to the next, gap included. */
  const step = (el: HTMLElement) => {
    const [first, second] = el.children as unknown as HTMLElement[];
    return first && second ? second.offsetLeft - first.offsetLeft : el.clientWidth;
  };

  const measure = () => {
    const el = slider.value;
    if (!el?.clientWidth) return;
    atStart.value = el.scrollLeft < 8;
    atEnd.value = el.scrollLeft + el.clientWidth > el.scrollWidth - 8;
    current.value = Math.round(el.scrollLeft / step(el));
  };

  const stop = () => {
    cancelAnimationFrame(frame);
    goal = undefined;
    if (slider.value) slider.value.style.scrollSnapType = '';
  };

  // Animated here because browsers skip their own smooth scrolling when Windows animations are off.
  // It only ever runs after a click, and is much shorter for people who asked for less motion.
  const showItem = (index: number) => {
    const el = slider.value;
    if (!el) return;
    stop();
    const last = Math.ceil((el.scrollWidth - el.clientWidth - 8) / step(el));
    goal = Math.min(Math.max(index, 0), Math.max(last, 0));
    const from = el.scrollLeft;
    const distance = Math.min(goal * step(el), el.scrollWidth - el.clientWidth) - from;
    const duration = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? DURATION / 2 : DURATION;
    const start = performance.now();
    el.style.scrollSnapType = 'none';
    const tick = (now: number) => {
      const time = Math.min(Math.max((now - start) / duration, 0), 1);
      el.scrollLeft = from + distance * easeOut(time);
      if (time < 1) frame = requestAnimationFrame(tick);
      else stop();
    };
    frame = requestAnimationFrame(tick);
  };
  /** Moves one item back or forward. */
  const slide = (direction: 1 | -1) => showItem((goal ?? current.value) + direction);

  // The list can be removed and created again, so follow the element itself.
  watch(slider, (el, _, onCleanup) => {
    if (!el) return;
    const observer = new ResizeObserver(measure);
    observer.observe(el);
    // Swiping or scrolling by hand takes over from a running slide.
    el.addEventListener('wheel', stop, { passive: true });
    el.addEventListener('pointerdown', stop, { passive: true });
    onCleanup(() => {
      cancelAnimationFrame(frame);
      goal = undefined;
      observer.disconnect();
    });
  });

  return { slider, atStart, atEnd, current, measure, slide, showItem, stop };
};
