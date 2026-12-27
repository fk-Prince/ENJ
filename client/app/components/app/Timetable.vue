<script setup lang="ts">
import type { ClassSchedule } from '~/api/types';

type Time = Pick<ClassSchedule, 'day' | 'starts_at' | 'ends_at'> & Partial<Pick<ClassSchedule, 'room'>>;
/** The classes of a week, by day and in the order of the day. A teacher who isn't chosen yet is null, and without one nothing is said about it. */
const props = defineProps<{ classes: { uuid: string; code: string; title: string; teacher?: string | null; schedules: Time[] }[]; /** Said about the ones without a schedule. */ none?: string }>();
const days = computed(() => DAY_NAMES.map((name, index) => ({
  name,
  times: props.classes.flatMap(({ schedules, ...item }) => schedules.filter(({ day }) => day === index + 1).map((time) => ({ ...item, ...time })))
    .sort((a, b) => a.starts_at.localeCompare(b.starts_at)),
})).filter(({ times }) => times.length));
const open = computed(() => props.classes.filter(({ schedules }) => !schedules.length));
</script>

<template>
  <div class="text-sm">
    <div v-if="days.length" class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,12rem),1fr))] gap-x-6 gap-y-6">
      <section v-for="day in days" :key="day.name" :aria-label="day.name" class="min-w-0">
        <h3 class="border-b border-app-line pb-2 font-semibold">{{ day.name }}</h3>
        <ol class="divide-y divide-app-line">
          <li v-for="time in day.times" :key="time.uuid + time.starts_at" class="break-words py-3">
            <p class="font-medium tabular-nums text-app-link">{{ timeRange(time.starts_at, time.ends_at) }}</p>
            <p class="mt-0.5 font-medium">{{ time.title }}</p>
            <p class="text-app-muted">{{ [time.code, time.room, time.teacher === null ? 'No teacher yet' : time.teacher].filter(Boolean).join(', ') }}</p>
          </li>
        </ol>
      </section>
    </div>
    <p v-if="open.length" class="break-words text-app-muted" :class="days.length ? 'mt-4' : ''">{{ none || 'No schedule yet' }}: {{ open.map(({ title }) => title).join(', ') }}.</p>
  </div>
</template>
