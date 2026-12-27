<script setup lang="ts">
import type { Course } from '~/api/types';

/** Courses to add together with a new program: new ones, or ones that other programs have too. */
const rows = defineModel<ProgramCourseItem[]>({ required: true });
const props = defineProps<{ errors: Record<string, string> }>();

const root = ref<HTMLElement>();
const problem = (index: number, field: string) => props.errors[`courses.${index}.${field}`];

const add = async () => {
  rows.value.push({ key: newKey(), code: '', title: '', units: 3 });
  await nextTick();
  root.value?.querySelector<HTMLElement>('li:last-child input')?.focus();
};
const remove = async (row: ProgramCourseItem) => {
  rows.value = rows.value.filter(({ key }) => key !== row.key);
  await nextTick();
  root.value?.querySelector<HTMLElement>('.app-button')?.focus();
};

/** Of every course that was found, for its row when it is chosen. */
const units = new Map<string, number>();
const { find, items } = usePeopleSearch(
  async (search) => {
    const found = (await apiRequest<{ data: Course[] }>('/api/courses', 'GET', search ? { search } : {})).data.filter(({ is_active }) => is_active);
    for (const course of found) units.set(course.uuid, course.units);
    return found.map(({ uuid, title, code }) => ({ uuid, name: title, detail: code }));
  },
  () => '',
);
/** There is nothing to choose from before the first course. */
const hasCourses = ref(false);
watch(items, (found) => { hasCourses.value ||= found.length > 0; });
const choices = computed(() => items.value.filter(({ value }) => !rows.value.some(({ uuid }) => uuid === value)));
const chosen = ref('');
const choose = async (uuid: string) => {
  const course = choices.value.find(({ value }) => value === uuid);
  if (course) rows.value.push({ key: newKey(), uuid, title: course.label, code: course.detail ?? '', units: units.get(uuid) ?? null });
  // Ready for the next one.
  await nextTick();
  chosen.value = '';
};
</script>

<template>
  <div ref="root" class="min-w-0">
    <AppAlert :message="errors.courses ?? ''" class="mb-4" />
    <ul v-if="rows.length" class="mb-5 space-y-4">
      <li v-for="(row, index) in rows" :key="row.key" class="flex items-start gap-2">
        <div v-if="row.uuid" class="min-w-0 flex-1 rounded-lg bg-app-raised px-4 py-2.5 text-sm">
          <p class="break-words font-medium">{{ row.title }}</p>
          <p class="break-words text-app-muted">{{ row.code }}{{ row.units === null ? '' : `, ${counted(Number(row.units), 'unit', 'units')}` }}</p>
          <p v-if="problem(index, 'uuid')" class="mt-1 text-xs text-app-danger">{{ problem(index, 'uuid') }}</p>
        </div>
        <div v-else class="grid min-w-0 flex-1 gap-x-8 gap-y-4 sm:grid-cols-[minmax(0,1fr)_10rem_6rem]">
          <AppInput v-model="row.title" label="Course title" required :maxlength="150" autocomplete="off" placeholder="Programming 1" :error="problem(index, 'title')" />
          <AppInput v-model="row.code" label="Course code" required :maxlength="30" autocomplete="off" placeholder="IT101" :error="problem(index, 'code')" />
          <AppInput v-model="row.units" label="Units" required type="number" min="0.5" max="9.5" step="0.5" :error="problem(index, 'units')" />
        </div>
        <button type="button" class="app-icon-button shrink-0" :class="row.uuid ? 'mt-2.5' : 'mt-6'" title="Remove" :aria-label="`Remove ${row.title || 'this course'}`" @click="remove(row)"><AppIcon name="trash" class="!size-4" /></button>
      </li>
    </ul>
    <div class="flex flex-wrap items-end gap-x-4 gap-y-4">
      <button type="button" class="app-button gap-2 !px-5" @click="add"><AppIcon name="plus" class="!size-4" />Add course</button>
      <AppCombobox v-if="hasCourses" v-model="chosen" label="Existing course" search remote :items="choices" placeholder="Choose a course" class="w-full sm:w-80" @find="find" @update:model-value="choose" />
    </div>
  </div>
</template>
