<script setup lang="ts">
import type { Activity, CourseDetails } from '~/api/types';

/** Handouts, texts and activities in rows. Students see how they did, others what it is worth. */
defineProps<{ items: Activity[]; course: CourseDetails; label: string }>();
const user = useUser();
const isStudent = computed(() => user.value?.role === 'student');
const day = (time: string) => formatDate(schoolDate(time), { month: 'short', day: 'numeric' });
</script>

<template>
  <table class="w-full table-fixed text-left text-[0.9375rem]">
    <caption class="sr-only">{{ label }}</caption>
    <thead class="text-xs">
      <tr class="[&>th]:bg-app-bg [&>th]:py-3 [&>th]:font-semibold">
        <th scope="col" class="rounded-l-lg px-2 sm:px-5">Section</th>
        <th v-if="isStudent" scope="col" class="hidden w-28 px-2 text-center sm:table-cell">Submitted</th>
        <th scope="col" class="w-16 px-1 text-center sm:w-24 sm:px-2" :class="isStudent ? '' : course.class ? 'max-sm:rounded-r-lg' : 'rounded-r-lg'">{{ isStudent ? 'Score' : 'Points' }}</th>
        <th v-if="course.class" scope="col" class="hidden w-24 px-2 text-center sm:table-cell" :class="isStudent ? '' : 'rounded-r-lg'">Due</th>
        <th v-if="isStudent" scope="col" class="w-14 rounded-r-lg px-1 text-center sm:w-20">Status</th>
      </tr>
    </thead>
    <tbody class="divide-y divide-app-line">
      <tr v-for="item in items" :key="item.uuid" class="relative transition-colors hover:bg-app-raised">
        <td class="px-2 py-2 sm:px-5">
          <NuxtLink :to="courseLink(course, item.uuid)" :title="activityType(item.type).label" class="flex min-h-12 items-center gap-2.5 sm:gap-4 font-medium after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:outline focus-visible:after:outline-[3px] focus-visible:after:-outline-offset-4 focus-visible:after:outline-accent-500">
            <AppIcon :name="activityType(item.type).icon" class="text-app-muted" />
            <span class="min-w-0"><span class="block break-words">{{ sectionTitle(course, item) }}<span v-if="course.class && !item.given_at" class="ml-3 whitespace-nowrap rounded-full bg-app-raised px-2.5 py-1 align-middle text-xs font-medium text-app-muted">Not given yet</span></span><span class="sr-only">{{ activityType(item.type).label }}</span><span v-if="item.due_at" class="mt-0.5 block text-xs font-normal text-app-muted sm:hidden">Due {{ day(item.due_at) }}</span></span>
          </NuxtLink>
        </td>
        <td v-if="isStudent" class="hidden px-2 sm:table-cell"><AppIcon v-if="item.submission" name="check" class="mx-auto text-app-link" /><span v-if="item.submission" class="sr-only">Yes</span></td>
        <td class="px-2 text-center tabular-nums">{{ isStudent ? scoreText(item) : item.max_score }}</td>
        <td v-if="course.class" class="hidden px-2 text-center tabular-nums sm:table-cell">{{ item.due_at ? day(item.due_at) : '' }}</td>
        <td v-if="isStudent" class="px-2">
          <AppIcon v-if="isDone(item)" name="check" class="mx-auto text-app-link" /><AppIcon v-else-if="item.is_opened" name="tilde" class="mx-auto" />
          <span class="sr-only">{{ isDone(item) ? 'Done' : item.is_opened ? 'Opened, not done yet' : 'Not opened yet' }}</span>
        </td>
      </tr>
    </tbody>
  </table>
</template>
