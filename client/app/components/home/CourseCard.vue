<script setup lang="ts">
import type { Course, DueActivity } from '~/api/types';

const props = defineProps<{ course: Course; /** For teachers: what waits for a grade in all their classes. */ toGrade?: DueActivity[] | null }>();

const today = useToday();
const total = computed(() => props.course.lessons_total ?? 0);
const user = useUser();
const isStudent = computed(() => user.value?.role === 'student');
/** Teachers go straight to one of their classes. */
const MOST = 4;
const classes = computed(() => (user.value?.role === 'teacher' ? props.course.classes.filter((item) => item.term.is_open) : []));
const waiting = (uuid: string) => (props.toGrade ?? []).reduce((sum, item) => sum + (item.class?.uuid === uuid ? item.waiting_count ?? 0 : 0), 0);
</script>

<template>
  <article class="group relative flex h-full flex-col overflow-hidden rounded-xl bg-app-card transition-colors hover:bg-app-raised">
    <div class="overflow-hidden">
      <CourseCover :course="course" class="h-36 w-full transition-transform duration-300 ease-out-expo group-hover:scale-105 motion-reduce:transform-none" />
    </div>
    <div class="flex flex-1 flex-col p-5">
      <h3 class="text-balance font-semibold leading-snug">
        <NuxtLink :to="coursePath(course.uuid)" class="after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none focus-visible:after:outline focus-visible:after:outline-[3px] focus-visible:after:-outline-offset-4 focus-visible:after:outline-accent-500">
          {{ course.title }}
        </NuxtLink>
      </h3>
      <p v-if="isStudent && teacherNames(course.classes)" class="mt-1 text-sm text-app-muted">{{ teacherNames(course.classes) }}</p>

      <dl v-if="course.next_lesson || course.next_activity" class="mt-4 space-y-1.5 text-sm">
        <div v-if="course.next_lesson" class="flex gap-3">
          <dt class="w-9 shrink-0 text-app-muted">Next</dt>
          <dd class="font-medium">{{ course.next_lesson.title }}</dd>
        </div>
        <div v-if="course.next_activity" class="flex gap-3">
          <dt class="w-9 shrink-0 text-app-muted">Due</dt>
          <dd class="font-medium">{{ relativeDay(schoolDate(course.next_activity.due_at), today) }}<span class="block font-normal text-app-muted">{{ course.next_activity.title }}</span></dd>
        </div>
      </dl>

      <p v-if="classes.length" class="mt-1 text-sm text-app-muted">{{ course.code }}</p>
      <ul v-if="classes.length" class="relative -mx-2 mt-3 space-y-1 text-sm">
        <li v-for="item in classes.slice(0, MOST)" :key="item.uuid">
          <NuxtLink :to="coursePath(course.uuid, undefined, item.uuid)" class="flex min-h-11 items-center gap-3 rounded-lg px-2 transition-colors hover:bg-app-ink/10">
            <span class="font-medium">{{ item.code }}</span>
            <span class="text-app-muted">{{ counted(item.students_count ?? 0, 'student', 'students') }}</span>
            <span v-if="waiting(item.uuid)" class="ml-auto font-medium text-app-link">{{ waiting(item.uuid) }} to grade</span>
            <AppIcon name="right" class="!size-3.5 shrink-0 text-app-muted" :class="waiting(item.uuid) ? '' : 'ml-auto'" />
          </NuxtLink>
        </li>
        <li v-if="classes.length > MOST" class="px-2 py-1 text-app-muted">and {{ classes.length - MOST }} more</li>
      </ul>

      <div v-if="!classes.length" class="mt-auto pt-5">
        <p v-if="!isStudent" class="text-sm text-app-muted">{{ classesLine(course.code, course.classes) }}</p>
        <p v-else-if="course.is_completed" class="flex items-center gap-2 text-sm font-medium text-app-link"><AppIcon name="check" class="!size-4" />All {{ total }} modules finished</p>
        <HomeProgress v-else-if="total" :done="course.lessons_done ?? 0" :total="total" :label="course.title" />
        <p v-else class="text-sm text-app-muted">No modules yet</p>
        <slot name="action" />
      </div>
    </div>
  </article>
</template>
