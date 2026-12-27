/** Pixels before a press counts as dragging instead of a click. */
const THRESHOLD = 6;

/**
 * Dragging with a mouse, finger or pen. Places to drop on have a `data-drop` attribute.
 * `drop` gets the value of the place where it was let go.
 */
export const useDrag = <T>(drop: (item: T, place: string) => void) => {
  /** What is being dragged, and where the pointer is. */
  const dragged = shallowRef<{ item: T; x: number; y: number }>();
  /** The place under the pointer. */
  const over = ref<string>();
  /** The click that comes right after letting go is not meant as one. */
  let isClickAfterDrag = false;
  let stop = () => {};

  const start = (event: PointerEvent, item: T) => {
    if (event.button !== 0 || !event.isPrimary) return;
    stop();
    const listening = new AbortController();
    stop = () => {
      listening.abort();
      dragged.value = undefined;
      over.value = undefined;
    };
    const move = ({ clientX: x, clientY: y }: PointerEvent) => {
      if (!dragged.value && Math.hypot(x - event.clientX, y - event.clientY) < THRESHOLD) return;
      dragged.value = { item, x, y };
      over.value = document.elementFromPoint(x, y)?.closest<HTMLElement>('[data-drop]')?.dataset.drop;
    };
    const end = () => {
      const place = over.value;
      if (dragged.value) {
        isClickAfterDrag = true;
        setTimeout(() => { isClickAfterDrag = false; });
      }
      stop();
      if (place !== undefined) drop(item, place);
    };
    const options = { signal: listening.signal };
    window.addEventListener('pointermove', move, options);
    window.addEventListener('pointerup', end, options);
    // The browser scrolls instead, or the window lost the pointer.
    window.addEventListener('pointercancel', stop, options);
  };
  onBeforeUnmount(() => stop());

  return { dragged, over, start, isClick: () => !isClickAfterDrag };
};
