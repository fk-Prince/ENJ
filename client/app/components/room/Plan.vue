<script setup lang="ts">
/**
 * A room from above, with the board at the top. It scrolls sideways in its own box.
 * The slot draws what is at a place, as a button with `data-place` and the given `tabindex`: the arrow keys go from one to the next,
 * so the whole plan is one stop for the Tab key. With `look` nothing can be pressed, and `label` says what it shows.
 */
const props = defineProps<{
  rows: number;
  columns: number;
  chairs: string[];
  label: string;
  look?: boolean;
  /** Places without a chair are drawn by the slot too. */
  every?: boolean;
  /** With space for a name on each chair. */
  wide?: boolean;
}>();
defineSlots<{ default?: (cell: { place: string; row: number; column: number; number: number | undefined; tabindex: number }) => unknown }>();

const numbers = computed(() => chairNumbers(props.chairs));
const places = computed(() => Array.from({ length: props.rows }, (_, row) => Array.from({ length: props.columns }, (_, column) => placeOf(row + 1, column + 1))));

const grid = ref<HTMLElement>();
const canStop = (place: string) => (props.every ? places.value.some((row) => row.includes(place)) : numbers.value.has(place));
const active = ref('');
const current = computed(() => (canStop(active.value) ? active.value : props.every ? placeOf(1, 1) : props.chairs[0] ?? ''));
const onFocus = (event: FocusEvent) => {
  active.value = (event.target as HTMLElement).dataset.place ?? active.value;
};
const focus = (place = current.value) => grid.value?.querySelector<HTMLElement>(`[data-place="${place}"]`)?.focus();
defineExpose({ focus });

/** The next place in this direction. Rows can have gaps, so up and down go to the nearest one. */
const nextPlace = (key: string) => {
  const [row, column] = placeParts(current.value);
  const stops = (at: number) => (places.value[at - 1] ?? []).filter(canStop);
  if (key === 'Home') return stops(row)[0];
  if (key === 'End') return stops(row).at(-1);
  if (key === 'ArrowLeft') return stops(row).filter((place) => placeParts(place)[1] < column).at(-1);
  if (key === 'ArrowRight') return stops(row).find((place) => placeParts(place)[1] > column);
  const step = key === 'ArrowUp' ? -1 : 1;
  const distance = (place: string) => Math.abs(placeParts(place)[1] - column);
  for (let at = row + step; at >= 1 && at <= props.rows; at += step) {
    const nearest = stops(at).sort((a, b) => distance(a) - distance(b))[0];
    if (nearest) return nearest;
  }
  return undefined;
};
const onKey = (event: KeyboardEvent) => {
  if (props.look || event.ctrlKey || event.metaKey || event.altKey) return;
  if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) return;
  // Also at the edge, so the page doesn't scroll away.
  event.preventDefault();
  const place = nextPlace(event.key);
  if (place) focus(place);
};
</script>

<template>
  <div class="mx-auto w-fit max-w-full">
    <p class="rounded-md bg-app-raised py-1.5 text-center text-xs font-medium text-app-muted" aria-hidden="true">Board</p>
    <div ref="grid" :role="look ? 'img' : 'grid'" :tabindex="look ? 0 : undefined" :aria-label="label" class="mt-3 overflow-x-auto p-1.5" @keydown="onKey" @focusin="onFocus">
      <div v-for="(row, index) in places" :key="index" :role="look ? undefined : 'row'" class="mb-1.5 flex w-max gap-1.5 last:mb-0">
        <!-- Places without a chair stay empty, so the chairs are in line. -->
        <div v-for="(place, side) in row" :key="place" :role="look ? undefined : 'gridcell'" class="grid shrink-0" :class="wide ? 'h-16 w-24' : 'size-11'">
          <slot v-if="every || numbers.has(place)" :place="place" :row="index + 1" :column="side + 1" :number="numbers.get(place)" :tabindex="place === current ? 0 : -1">
            <span class="grid place-items-center rounded-lg bg-secondary-700 text-sm font-medium tabular-nums text-white">{{ numbers.get(place) }}</span>
          </slot>
        </div>
      </div>
    </div>
  </div>
</template>
