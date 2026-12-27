<script setup lang="ts">
import type { DueActivity, Course } from '~/api/types';

definePageMeta({ layout: 'app' });
useSeoMeta({ title: 'Calendar | ENJ Universal Skills Development Institute' });

type View = 'week' | 'month' | 'agenda' | 'timetable';
const VIEWS: { id: View; label: string }[] = [{ id: 'week', label: 'Week' }, { id: 'month', label: 'Month' }, { id: 'agenda', label: 'Agenda' }, { id: 'timetable', label: 'Timetable' }];
const PHONE = '(max-width: 639px)';

const today = useToday();
const view = ref<View>('month');
const date = ref(today.value);
const month = ref(firstOfMonth(date.value));
// Seven columns are too narrow to read on a phone.
onMounted(() => {
  if (window.matchMedia(PHONE).matches) view.value = 'agenda';
});

const go = (day: string) => {
  date.value = day;
  month.value = firstOfMonth(day);
};
const openDay = (day: string) => {
  go(day);
  view.value = window.matchMedia(PHONE).matches ? 'agenda' : 'week';
};
const move = (step: 1 | -1) => go(view.value === 'month' ? moveMonth(date.value, step) : addDays(date.value, 7 * step));
const heading = computed(() => {
  if (view.value === 'month') return formatDate(date.value, { month: 'long', year: 'numeric' });
  const days = weekDays(date.value);
  return `${formatDate(days[0]!, { month: 'short', day: 'numeric' })} to ${formatDate(days[6]!, { month: 'short', day: 'numeric', year: 'numeric' })}`;
});

// One request per month. A week always lies within the weeks shown for its month.
const load = (day: string) => {
  const days = monthDays(day, 6);
  return loadData<DueActivity[]>('/api/calendar', { from: days[0], to: days.at(-1) });
};
const shownMonth = computed(() => firstOfMonth(date.value));
const { data, error, refresh } = useAsyncData(() => `calendar-${shownMonth.value}`, () => load(shownMonth.value), { lazy: true });
const { data: pickerData } = useAsyncData(() => `calendar-${month.value}`, () => load(month.value), { lazy: true });

const { data: allCourses, error: coursesError, refresh: loadCourses } = useApi<Course[]>('/api/courses');
const courses = computed(() => (allCourses.value ?? []).filter((course) => course.is_active));
const hidden = ref<string[]>([]);
const isAllShown = computed(() => !hidden.value.length);
const toggleAll = () => {
  hidden.value = isAllShown.value ? courses.value.map((course) => course.uuid) : [];
};
const toggle = (uuid: string) => {
  hidden.value = hidden.value.includes(uuid) ? hidden.value.filter((item) => item !== uuid) : [...hidden.value, uuid];
};
const visible = (list?: DueActivity[] | null) => (list ?? []).filter((item) => item.course && !hidden.value.includes(item.course.uuid));
const items = computed(() => visible(data.value).map((item) => calendarItem(item, courses.value)));
const dueDays = computed(() => visible(pickerData.value).map((item) => schoolDate(item.due_at)));

/** When their classes meet, every week. Admins see all classes, so for them there is nothing like that. */
const user = useUser();
const views = computed(() => VIEWS.filter(({ id }) => id !== 'timetable' || !isAdminRole(user.value?.role)));
const timetable = computed(() => courses.value.filter(({ uuid }) => !hidden.value.includes(uuid)).flatMap((course) => course.classes.filter((item) => item.term.is_open)
  .map((item) => ({ uuid: item.uuid, code: item.code, title: course.title, teacher: item.teacher?.name ?? null, schedules: item.schedules ?? [] }))));
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">Calendar</h1>
    <div class="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_19rem]">
      <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-3">
          <template v-if="view !== 'timetable'">
          <button type="button" class="app-button" @click="go(today)">Today</button>
          <button type="button" class="app-icon-button" :aria-label="view === 'month' ? 'Previous month' : 'Previous week'" @click="move(-1)"><AppIcon name="left" class="!size-4" /></button>
          <button type="button" class="app-icon-button" :aria-label="view === 'month' ? 'Next month' : 'Next week'" @click="move(1)"><AppIcon name="right" class="!size-4" /></button>
          <p class="font-semibold" aria-live="polite">{{ heading }}</p>
          </template>
          <p v-else class="flex min-h-11 items-center font-semibold">Every week</p>
          <AppPillTabs v-model="view" :tabs="views" label="View" panel="calendar" class="sm:ml-auto" />
        </div>
        <div id="calendar" role="tabpanel" :aria-labelledby="`tab-${view}`" class="mt-4">
          <AppLoad v-if="view === 'timetable'" :data="allCourses" :error="coursesError" what="your timetable" @retry="loadCourses()">
            <div class="app-card"><AppTimetable v-if="timetable.length" :classes="timetable" /><p v-else class="text-app-muted">You have no classes to show here.</p></div>
          </AppLoad>
          <AppLoad v-else :data="data" :error="error" what="the calendar" @retry="refresh()">
            <CalendarWeek v-if="view === 'week'" :date="date" :items="items" />
            <CalendarMonth v-else-if="view === 'month'" :date="date" :items="items" @open="openDay" />
            <CalendarAgenda v-else :date="date" :items="items" />
          </AppLoad>
        </div>
      </div>

      <div class="grid gap-5 sm:max-xl:grid-cols-2">
        <section class="app-card" :class="view === 'month' ? 'max-sm:hidden' : ''"><AppMonthPicker v-model:month="month" :selected="date" :due="dueDays" @select="go" /></section>
        <fieldset v-if="courses.length" class="app-card min-w-0">
          <legend class="sr-only">Courses in the calendar</legend>
          <label class="flex min-h-11 cursor-pointer items-center justify-between gap-3 border-b border-app-line pb-2 font-semibold">Courses<input type="checkbox" class="app-check" aria-label="Show all courses" :checked="isAllShown" :indeterminate="!isAllShown && hidden.length < courses.length" @change="toggleAll" /></label>
          <ul class="mt-2">
            <li v-for="(course, index) in courses" :key="course.uuid">
              <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm">
                <span class="size-3 shrink-0 rounded-full" :class="courseColor(index)" aria-hidden="true" />
                <span class="min-w-0 flex-1 break-words">{{ course.title }}</span>
                <input type="checkbox" class="app-check" :checked="!hidden.includes(course.uuid)" @change="toggle(course.uuid)" />
              </label>
            </li>
          </ul>
        </fieldset>
      </div>
    </div>
  </div>
</template>
