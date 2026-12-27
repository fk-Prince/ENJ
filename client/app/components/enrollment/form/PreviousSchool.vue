<script setup lang="ts">
import type { CreditedSubject, EnrollmentSubjects, TermEnrollment } from '~/api/types';

/** Step 3: where they studied before. For transferees also the subjects that count here. */
const props = defineProps<{ enrollment: TermEnrollment; errors: Record<string, string> }>();

const LEVELS = ['Grade 10', 'Grade 11', 'Grade 12', '1st year college', '2nd year college', '3rd year college', '4th year college', 'Vocational', 'ALS'];
const saved = props.enrollment.previous_school;
const form = reactive({ name: saved?.name ?? '', level: saved?.level ?? '', school_year: saved?.school_year ?? '' });
/** What was saved stays in the list, also when it is something else. */
const withSaved = (texts: string[], now?: string | null) => [...texts, ...(now && !texts.includes(now) ? [now] : [])].map((text) => ({ value: text, label: text }));

const today = useToday();
const isTransferee = computed(() => props.enrollment.student_type === 'transferee');
/** They have a record here, so this step can stay empty. */
const isOptional = computed(() => hasRecord(props.enrollment.student_type));
const levelItems = computed(() => [...(isOptional.value ? [{ value: '', label: 'Not chosen' }] : []), ...withSaved(LEVELS, saved?.level)]);
const schoolYearItems = computed(() => {
  const newest = schoolYearOf(today.value);
  return [{ value: '', label: 'Not chosen' }, ...withSaved(Array.from({ length: 40 }, (_, index) => schoolYearText(newest - index)), saved?.school_year)];
});

// Subjects to credit
interface Row { key: string; title: string; course_uuid: string; grade: string; units: number | '' }
const rowOf = ({ course, title, grade, units }: CreditedSubject): Row => ({ key: newKey(), title, course_uuid: course.uuid, grade, units });
const rows = ref<Row[]>((props.enrollment.credits ?? []).map(rowOf));
const isBlank = (row: Row) => !row.title.trim() && !row.course_uuid && !row.grade.trim() && row.units === '';
const total = computed(() => rows.value.reduce((sum, { units }) => sum + (Number(units) || 0), 0));

type CourseItem = { uuid: string; code: string; title: string; units?: number };
const courses = shallowRef<CourseItem[]>();
const coursesError = shallowRef<unknown>();
let latest = 0;
/** The courses of the program, and the ones that were credited before. */
const loadCourses = async () => {
  const mine = ++latest;
  coursesError.value = undefined;
  try {
    const { courses: offered } = await loadData<EnrollmentSubjects>(`/api/term-enrollments/${props.enrollment.uuid}/subjects`);
    if (mine !== latest) return;
    const known: CourseItem[] = [...offered, ...(props.enrollment.credits ?? []).map(({ course }) => course)];
    courses.value = [...new Map(known.reverse().map((course) => [course.uuid, course])).values()].sort((a, b) => a.title.localeCompare(b.title));
    // Of another program than before.
    for (const row of rows.value) if (!courses.value.some(({ uuid }) => uuid === row.course_uuid)) row.course_uuid = '';
  } catch (error) {
    if (mine === latest) coursesError.value = error;
  }
};
onMounted(() => watch(() => isTransferee.value && [props.enrollment.program, props.enrollment.school, props.enrollment.term].map(({ uuid }) => uuid).join(), (isNeeded) => {
  if (isNeeded) void loadCourses();
}, { immediate: true }));
onBeforeUnmount(() => { latest++; });
/** Each course counts once. */
const itemsFor = (row: Row) => (courses.value ?? [])
  .filter(({ uuid }) => !rows.value.some((other) => other.key !== row.key && other.course_uuid === uuid))
  .map(({ uuid, title, code, units }) => ({ value: uuid, label: title, detail: units === undefined ? code : `${code}, ${counted(units, 'unit', 'units')}` }));
const setCourse = (row: Row, uuid: string) => {
  row.course_uuid = uuid;
  if (row.units === '') row.units = courses.value?.find((course) => course.uuid === uuid)?.units ?? '';
};

const id = useId();
const list = ref<HTMLElement>();
const add = async () => {
  rows.value.push({ key: newKey(), title: '', course_uuid: '', grade: '', units: '' });
  await nextTick();
  list.value?.querySelector<HTMLElement>('li:last-child input')?.focus();
};
const remove = async (row: Row) => {
  rows.value = rows.value.filter(({ key }) => key !== row.key);
  await nextTick();
  list.value?.querySelector<HTMLElement>('[data-add]')?.focus();
};
/** The API counts the rows, so keep each error with its own row when one is removed. */
const problems = ref<Record<string, Record<string, string | undefined>>>({});
watch(() => props.errors, (errors) => {
  problems.value = Object.fromEntries(rows.value.map(({ key }, index) => [key, Object.fromEntries(['title', 'course_uuid', 'grade', 'units'].map((part) => [part, errors[`credits.${index}.${part}`]]))]));
}, { immediate: true });

const look = () => JSON.stringify([form, isTransferee.value && rows.value.filter((row) => !isBlank(row))]);
const before = look();

defineExpose({
  isChanged: computed(() => look() !== before),
  /** Whether it can be skipped. */
  isEmpty: computed(() => isOptional.value && !form.name.trim() && !form.level && !form.school_year),
  save: async () => {
    rows.value = rows.value.filter((row) => !isBlank(row));
    const { data } = await apiRequest<{ data: TermEnrollment }>(`/api/term-enrollments/${props.enrollment.uuid}/previous-school`, 'PUT', {
      ...form, ...(isTransferee.value ? { credits: rows.value.map(({ key: _, ...row }) => ({ ...row, units: row.units === '' ? null : row.units })) } : {}),
    });
    return data;
  },
});
</script>

<template>
  <div class="space-y-6">
    <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
      <AppInput v-model="form.name" label="School name" :required="!isOptional" :maxlength="150" autocomplete="off" :error="errors.name" class="sm:col-span-2 xl:col-span-1" />
      <AppCombobox v-model="form.level" label="Last level completed" :required="!isOptional" :items="levelItems" :error="errors.level" />
      <AppCombobox v-model="form.school_year" label="School year" search :items="schoolYearItems" :error="errors.school_year" />
    </div>

    <div v-if="isTransferee" ref="list" role="group" :aria-labelledby="`${id}-credits`" class="border-t border-app-line pt-6">
      <h3 :id="`${id}-credits`" class="font-semibold">Subjects to credit</h3>
      <AppAlert :message="errors.credits ?? ''" class="mt-3" />
      <AppLoad :data="courses" :error="coursesError" what="courses" class="mt-2" @retry="loadCourses">
        <p v-if="!courses?.length" class="mt-2 text-sm text-app-muted">{{ enrollment.program.name }} has no courses to choose from yet.</p>
        <template v-else>
          <ul v-if="rows.length" class="mt-4 divide-y divide-app-line border-y border-app-line">
            <li v-for="(row, index) in rows" :key="row.key" class="flex items-start gap-2 py-4">
              <div role="group" :aria-label="`Subject ${index + 1}`" class="grid min-w-0 flex-1 grid-cols-2 gap-x-4 gap-y-4 sm:gap-x-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_7rem_7rem]">
                <AppInput v-model="row.title" label="Subject there" required :maxlength="150" autocomplete="off" :error="problems[row.key]?.title" class="max-sm:col-span-2" />
                <AppCombobox :model-value="row.course_uuid" label="Counts here as" required search :items="itemsFor(row)" placeholder="Choose a course" :error="problems[row.key]?.course_uuid" class="min-w-0 max-sm:col-span-2" @update:model-value="setCourse(row, $event)" />
                <AppInput v-model="row.grade" label="Grade" required :maxlength="20" autocomplete="off" :error="problems[row.key]?.grade" />
                <AppInput v-model="row.units" label="Units" required type="number" min="0.5" max="30" step="0.5" :error="problems[row.key]?.units" />
              </div>
              <button type="button" class="app-icon-button mt-6 shrink-0" :aria-label="`Remove ${row.title.trim() || `subject ${index + 1}`}`" @click="remove(row)"><AppIcon name="trash" class="!size-4" /></button>
            </li>
          </ul>
          <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
            <button type="button" data-add class="app-button gap-2" @click="add"><AppIcon name="plus" class="!size-4" />Add subject</button>
            <p v-if="rows.length" role="status" class="text-sm">Total: <span class="font-semibold tabular-nums">{{ counted(total, 'unit', 'units') }}</span></p>
          </div>
        </template>
      </AppLoad>
    </div>
  </div>
</template>
