<script setup lang="ts">
import type { EnrollmentClass, SubjectProblem } from '~/api/types';

/** Subjects to choose one by one, for an irregular student. Each gets its best class at once, and another one can be chosen. */
const chosen = defineModel<string[]>({ required: true });
const props = defineProps<{ classes: EnrollmentClass[]; /** Courses where every class is full. */ fullCourses: string[]; maxUnits: number; problems: SubjectProblem[]; error?: string }>();
defineEmits<{ problems: [] }>();

const LONG = 8;
const id = useId();
const search = ref('');
const onlyChosen = ref(false);
const picked = computed(() => props.classes.filter(({ uuid }) => chosen.value.includes(uuid)));
const units = computed(() => unitsOf(picked.value));
const isLong = computed(() => classesByCourse(props.classes).length > LONG);
const courses = computed(() => classesByCourse(onlyChosen.value ? picked.value : isLong.value && search.value.trim() ? props.classes.filter((item) => isClassFound(item, search.value.trim())) : props.classes));
watch(() => !picked.value.length, (isEmpty) => {
  if (isEmpty) onlyChosen.value = false;
});

const isPicked = (course: string) => picked.value.some((item) => item.course.uuid === course);
const withoutCourse = (course: string) => picked.value.filter((item) => item.course.uuid !== course);
const choose = (item: EnrollmentClass) => {
  chosen.value = [...withoutCourse(item.course.uuid).map(({ uuid }) => uuid), item.uuid];
};
const toggle = (course: string) => {
  const others = withoutCourse(course);
  // The list can show only some of its classes.
  const best = isPicked(course) ? undefined : bestClass(props.classes.filter((item) => item.course.uuid === course), others);
  chosen.value = [...others, ...(best ? [best] : [])].map(({ uuid }) => uuid);
};
/** What was chosen can always be taken out again. */
const isBlocked = (item: EnrollmentClass) => props.fullCourses.includes(item.course.uuid) && !chosen.value.includes(item.uuid);
/** Names a class that has places, next to a full one that is chosen. */
const note = (item: EnrollmentClass) => (chosen.value.includes(item.uuid) && !props.fullCourses.includes(item.course.uuid)
  ? otherPlaces('Class', item, props.classes.filter(({ course }) => course.uuid === item.course.uuid), placesLeft)
  : '');
const spoken = computed(() => picked.value.map(note).filter(Boolean).join(' '));
const wrong = (item: EnrollmentClass) => (chosen.value.includes(item.uuid) ? problemsOfClass(props.problems, item.uuid) : []);
</script>

<template>
  <div class="text-sm">
    <AppSearch v-if="isLong && !onlyChosen" v-model="search" label="Find a subject" placeholder="Search by subject, class or teacher" class="mb-3 sm:max-w-md" @keydown.enter.prevent />
    <!-- Stays in sight while the list scrolls. -->
    <div class="sticky top-0 z-10 flex flex-wrap items-center gap-x-5 border-y border-app-line bg-app-card py-1">
      <p class="flex min-h-11 items-center font-semibold tabular-nums" :class="units > maxUnits ? 'text-app-danger' : ''">{{ units }} of {{ maxUnits }} units</p>
      <button v-if="problems.length" type="button" class="min-h-11 font-medium text-app-danger underline underline-offset-4" @click="$emit('problems')">{{ counted(problems.length, 'problem', 'problems') }}</button>
      <button v-if="picked.length" type="button" class="ml-auto min-h-11 font-medium text-app-link underline underline-offset-4" @click="onlyChosen = !onlyChosen">{{ onlyChosen ? 'Back to the list' : `See ${picked.length} chosen` }}</button>
    </div>
    <p v-if="error" :id="`${id}-error`" class="mt-3 text-xs text-app-danger">{{ error }}</p>
    <ul v-if="courses.length" class="divide-y divide-app-line border-b border-app-line">
      <li v-for="{ course, classes: options } in courses" :key="course.uuid" role="group" :aria-labelledby="`${id}-${course.uuid}`" class="grid gap-x-8 gap-y-2 py-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
        <div class="min-w-0 break-words lg:py-2.5">
          <label class="flex min-h-11 items-start gap-3" :class="fullCourses.includes(course.uuid) && !isPicked(course.uuid) ? 'cursor-not-allowed' : 'cursor-pointer'">
            <input type="checkbox" class="app-check mt-0.5 scroll-mt-20 disabled:cursor-not-allowed disabled:opacity-60" :checked="isPicked(course.uuid)" :disabled="fullCourses.includes(course.uuid) && !isPicked(course.uuid)" :aria-invalid="!!error || undefined" :aria-describedby="[error ? `${id}-error` : '', fullCourses.includes(course.uuid) ? `${id}-${course.uuid}-full` : ''].filter(Boolean).join(' ') || undefined" @change="toggle(course.uuid)" />
            <span class="min-w-0"><span :id="`${id}-${course.uuid}`" class="block font-medium">{{ course.title }}</span><span class="block text-app-muted">{{ course.code }}, {{ counted(course.units, 'unit', 'units') }}</span></span>
          </label>
          <p v-if="course.prerequisites.length" class="pl-7 text-app-muted">{{ course.prerequisites.length === 1 ? 'Prerequisite' : 'Prerequisites' }}: {{ course.prerequisites.map(({ code }) => code).join(', ') }}</p>
          <p v-if="fullCourses.includes(course.uuid)" :id="`${id}-${course.uuid}-full`" class="mt-1 text-pretty pl-7">Every class of {{ course.title }} is full. Add a class or raise a maximum first.</p>
        </div>
        <div class="min-w-0 space-y-2">
          <div v-for="item in options" :key="item.uuid">
            <label class="flex min-h-11 items-start gap-3 rounded-lg border-[1.5px] px-4 py-2.5 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/50" :class="chosen.includes(item.uuid) ? 'cursor-pointer border-primary-500 bg-primary-500/10' : isBlocked(item) ? 'cursor-not-allowed border-app-line bg-app-bg text-app-muted' : error ? 'cursor-pointer border-app-danger bg-app-bg' : 'cursor-pointer border-app-line bg-app-bg hover:bg-app-raised'">
              <input type="radio" :name="`${id}-${course.uuid}-class`" class="app-check mt-0.5 scroll-mt-20 disabled:cursor-not-allowed disabled:opacity-60" :checked="chosen.includes(item.uuid)" :disabled="isBlocked(item)" :aria-describedby="[wrong(item).length ? `${id}-${item.uuid}` : '', fullCourses.includes(course.uuid) ? `${id}-${course.uuid}-full` : ''].filter(Boolean).join(' ') || undefined" @change="choose(item)" />
              <span class="grid min-w-0 flex-1 gap-x-4 gap-y-1 break-words sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
                <span class="min-w-0"><span class="font-medium">Class {{ item.code }}</span><span class="block text-app-muted">{{ item.teacher ?? 'No teacher yet' }}</span><span v-if="placesLeft(item) && !fullCourses.includes(course.uuid)" class="block tabular-nums text-app-muted">{{ placesText(placesLeft(item)!) }}</span></span>
                <EnrollmentTimes :schedules="item.schedules" :none="TIME_FOLLOWS" />
              </span>
              <CourseFullBadge v-if="isClassFull(item) || fullCourses.includes(course.uuid)" />
            </label>
            <p v-if="note(item)" class="mt-1.5 text-pretty">{{ note(item) }}</p>
            <div v-if="wrong(item).length" :id="`${id}-${item.uuid}`" class="mt-1.5 space-y-1 text-xs text-app-danger"><p v-for="problem in wrong(item)" :key="problem.text">{{ problem.text }}</p></div>
          </div>
        </div>
      </li>
    </ul>
    <p v-else class="border-b border-app-line py-6 text-app-muted">No subjects match. Try part of a title, code or teacher.</p>
    <p role="status" class="sr-only">{{ spoken }}</p>
  </div>
</template>
