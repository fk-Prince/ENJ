<script setup lang="ts">
/** Puts the chairs of a room on a grid: one at a time, several by dragging the mouse, or a number of them from the front. */
const rows = defineModel<number>('rows', { required: true });
const columns = defineModel<number>('columns', { required: true });
const chairs = defineModel<string[]>('chairs', { required: true });
const props = defineProps<{ errors: Record<string, string> }>();

const id = useId();
const taken = computed(() => new Set(chairs.value));
const set = (place: string, isChair: boolean) => {
  if (taken.value.has(place) === isChair) return;
  chairs.value = isChair ? sortChairs([...chairs.value, place]) : chairs.value.filter((chair) => chair !== place);
};

/** What is typed. It counts after leaving the field, otherwise typing 12 would first make it 1 and lose chairs. */
const typed = reactive({ rows: rows.value as number | string, columns: columns.value as number | string });
const resize = (side: 'rows' | 'columns') => {
  // The models only change after the parent did, so go on with the new number itself.
  const size = { rows: rows.value, columns: columns.value };
  const wanted = Math.floor(Number(typed[side]));
  if (wanted) size[side] = Math.min(Math.max(wanted, 1), MAX_ROOM_SIDE);
  typed[side] = size[side];
  rows.value = size.rows;
  columns.value = size.columns;
  if (chairs.value.length) chairs.value = sortChairs(chairs.value, size.rows, size.columns);
};

const count = ref<number | ''>(chairs.value.length || '');
const tooMany = ref('');
const countProblem = useFieldError(() => props.errors.chairs, () => [chairs.value, count.value]);
const problem = computed(() => tooMany.value || countProblem.value);
watch(chairs, ({ length }) => {
  count.value = length || '';
});
watch([count, rows, columns], () => {
  tooMany.value = '';
});
const fill = () => {
  const wanted = Math.floor(Number(count.value));
  const most = rows.value * columns.value;
  if (wanted < 1) tooMany.value = 'Enter how many chairs there are.';
  else if (wanted > most) tooMany.value = `${counted(rows.value, 'row', 'rows')} of ${columns.value} ${rows.value === 1 ? 'has' : 'have'} space for ${counted(most, 'chair', 'chairs')}. Add rows or columns first.`;
  else chairs.value = chairsFromFront(wanted, columns.value);
};

/** While the mouse is down: whether the places it goes over get a chair or lose it. A finger scrolls instead. */
const painting = ref<boolean>();
/** The click after pressing the mouse is already done. */
let isDone = false;
const start = (event: PointerEvent, place: string) => {
  if (event.pointerType !== 'mouse' || event.button !== 0) return;
  painting.value = !taken.value.has(place);
  isDone = true;
  set(place, painting.value);
};
const over = (event: PointerEvent, place: string) => {
  if (painting.value !== undefined && event.buttons === 1) set(place, painting.value);
};
const stop = () => {
  painting.value = undefined;
  setTimeout(() => { isDone = false; });
};
const press = (place: string) => {
  if (!isDone) set(place, !taken.value.has(place));
};
onMounted(() => window.addEventListener('pointerup', stop));
onBeforeUnmount(() => window.removeEventListener('pointerup', stop));
</script>

<template>
  <div class="min-w-0">
    <div class="flex flex-wrap items-end gap-x-4 gap-y-4">
      <AppInput v-model="typed.rows" label="Rows" required type="number" min="1" :max="MAX_ROOM_SIDE" :error="errors.rows_count" class="w-24" @change="resize('rows')" @keydown.enter.prevent="resize('rows')" />
      <AppInput v-model="typed.columns" label="Columns" required type="number" min="1" :max="MAX_ROOM_SIDE" :error="errors.columns_count" class="w-24" @change="resize('columns')" @keydown.enter.prevent="resize('columns')" />
      <div class="flex items-end gap-2">
        <div class="w-24">
          <label :for="`${id}-count`" class="app-label">Chairs<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span></label>
          <input :id="`${id}-count`" v-model.number="count" type="number" min="1" :max="rows * columns" class="app-input" :class="problem ? '!border-app-danger' : ''" :aria-invalid="!!problem" :aria-describedby="`${id}-problem`" @keydown.enter.prevent="fill" />
        </div>
        <button type="button" class="app-button" @click="fill">Place from the front</button>
      </div>
      <button type="button" class="app-button" :disabled="!chairs.length" @click="chairs = []">Clear</button>
    </div>
    <p :id="`${id}-problem`" class="text-xs text-app-danger" :class="problem ? 'mt-1.5' : ''" role="alert">{{ problem }}</p>

    <div class="mt-6 rounded-xl bg-app-bg px-2 py-4 sm:p-5">
      <div class="mb-4 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-1.5">
        <p role="status" class="font-semibold tabular-nums">{{ counted(chairs.length, 'chair', 'chairs') }}</p>
        <p class="text-sm text-app-muted">Press a place to add or remove a chair.</p>
      </div>
      <RoomPlan v-slot="{ place, row, column, number, tabindex }" every :rows="rows" :columns="columns" :chairs="chairs" label="Places for chairs" class="select-none">
        <button
          type="button"
          class="rounded-lg text-sm font-medium tabular-nums transition-colors"
          :class="number ? 'bg-secondary-700 text-white hover:bg-secondary-600' : 'border-[1.5px] border-dashed border-app-line hover:border-app-muted hover:bg-app-raised'"
          :data-place="place"
          :tabindex="tabindex"
          :aria-pressed="!!number"
          :aria-label="`Row ${row}, place ${column}, ${number ? `chair ${number}` : 'empty'}`"
          @pointerdown="start($event, place)"
          @pointerenter="over($event, place)"
          @click="press(place)"
        >{{ number }}</button>
      </RoomPlan>
    </div>
  </div>
</template>
