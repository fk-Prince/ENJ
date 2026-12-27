<script setup lang="ts">
import type { CourseDetails } from '~/api/types';

/** Everything that is due in one course. */
const props = defineProps<{ course: CourseDetails }>();
type View = 'month' | 'agenda';
const VIEWS: { id: View; label: string }[] = [{ id: 'month', label: 'Month' }, { id: 'agenda', label: 'Week' }];

const today = useToday();
const view = ref<View>('month');
const date = ref(today.value);
const move = (step: 1 | -1) => {
  date.value = view.value === 'month' ? moveMonth(date.value, step) : addDays(date.value, 7 * step);
};
const openDay = (day: string) => {
  date.value = day;
  view.value = 'agenda';
};
const heading = computed(() => view.value === 'month' ? formatDate(date.value, { month: 'long', year: 'numeric' }) : `Week of ${formatDate(weekDays(date.value)[0]!, { month: 'long', day: 'numeric' })}`);
const items = computed(() => props.course.activities.flatMap((item) => (item.due_at ? [calendarItem({ ...item, due_at: item.due_at, course: props.course, class: props.course.class ?? undefined }, [props.course])] : [])).sort((a, b) => a.date.localeCompare(b.date) || a.hour - b.hour));
</script>

<template>
  <section aria-labelledby="calendar-title">
    <div class="flex flex-wrap items-center gap-2">
      <h2 id="calendar-title" class="text-lg font-semibold">Calendar</h2>
      <span class="ml-auto flex items-center">
        <button type="button" class="app-icon-button" :aria-label="view === 'month' ? 'Previous month' : 'Previous week'" @click="move(-1)"><AppIcon name="left" class="!size-4" /></button>
        <span class="min-w-36 text-center text-sm font-semibold" aria-live="polite">{{ heading }}</span>
        <button type="button" class="app-icon-button" :aria-label="view === 'month' ? 'Next month' : 'Next week'" @click="move(1)"><AppIcon name="right" class="!size-4" /></button>
      </span>
      <AppPillTabs v-model="view" :tabs="VIEWS" label="View" panel="course-calendar" />
    </div>
    <div id="course-calendar" role="tabpanel" :aria-labelledby="`tab-${view}`" class="mt-4">
      <CalendarMonth v-if="view === 'month'" :date="date" :items="items" @open="openDay" />
      <CalendarAgenda v-else :date="date" :items="items" />
    </div>
  </section>
</template>
