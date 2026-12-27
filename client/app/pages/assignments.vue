<script setup lang="ts">
import type { DueActivity } from '~/api/types';

// The old address still works.
definePageMeta({ layout: 'app', alias: '/activities' });
useSeoMeta({ title: 'Assignments | ENJ Universal Skills Development Institute' });

const today = useToday();
const user = useUser();
const isStudent = computed(() => user.value?.role === 'student');
const isTeacher = computed(() => user.value?.role === 'teacher');
const { data, error, refresh } = useApi<DueActivity[]>('/api/activities');
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">Assignments</h1>
    <p class="mt-2 text-app-muted">{{ isStudent ? 'What you still have to submit, earliest first.' : isTeacher ? 'What waits for a grade, and what is due next. Add new ones on the page of a course.' : 'Everything that is due, earliest first. Add new ones on the page of a course.' }}</p>
    <HomeToHandIn v-if="isStudent" class="mt-6" />
    <HomeToGrade v-if="isTeacher" all class="mt-6" />
    <h2 v-if="isTeacher" class="mt-8 text-lg font-semibold">Due</h2>
    <AppLoad v-if="!isStudent" :data="data" :error="error" what="assignments" class="mt-6" @retry="refresh()">
      <ul v-if="data?.length" class="mt-6 divide-y divide-app-line overflow-hidden rounded-xl bg-app-card">
        <li v-for="item in data" :key="dueKey(item)">
          <NuxtLink :to="coursePath(item.course?.uuid, item.uuid, item.class?.uuid)" class="flex min-h-16 flex-wrap items-center gap-x-6 gap-y-1 px-4 py-3 transition-colors hover:bg-app-raised sm:px-6">
            <span class="min-w-0 flex-1 basis-52"><span class="block font-medium">{{ item.title }}</span><span class="block text-sm text-app-muted">{{ item.course?.title }}<template v-if="item.class"> - {{ item.class.code }}</template></span></span>
            <span class="text-sm" :class="schoolDate(item.due_at) === today ? 'font-semibold' : 'text-app-muted'">{{ relativeDay(schoolDate(item.due_at), today) }}, {{ schoolTime(item.due_at) }}</span>
          </NuxtLink>
        </li>
      </ul>
      <p v-else class="app-card mt-6 text-app-muted">Nothing is due.</p>
    </AppLoad>
  </div>
</template>
