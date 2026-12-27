<script setup lang="ts">
import type { Course } from '~/api/types';

/** A course in the list of a program. */
const props = defineProps<{ course: Course; programId: string }>();
defineEmits<{ edit: []; toggle: [] }>();
const others = computed(() => (props.course.programs ?? []).filter(({ uuid }) => uuid !== props.programId).map(({ code }) => code).join(', '));
</script>

<template>
  <li class="flex flex-wrap gap-x-5 gap-y-3 py-5 first:pt-0 last:pb-0 sm:flex-nowrap">
    <CourseCover :course="course" class="h-20 w-32 shrink-0 rounded-lg" :class="course.is_active ? '' : 'opacity-60 grayscale'" />
    <div class="order-last min-w-0 flex-1 basis-full sm:order-none sm:basis-auto">
      <h3 class="break-words font-semibold leading-snug"><NuxtLink :to="coursePath(course.uuid)" class="underline-offset-4 hover:underline">{{ course.title }}</NuxtLink></h3>
      <p class="mt-0.5 break-words text-sm text-app-muted">{{ course.code }}, {{ counted(course.units, 'unit', 'units') }}{{ others ? `, also in ${others}` : '' }}</p>
      <p v-if="course.prerequisites?.length" class="mt-0.5 break-words text-sm text-app-muted">{{ course.prerequisites.length === 1 ? 'Prerequisite' : 'Prerequisites' }}: {{ course.prerequisites.map(({ code }) => code).join(', ') }}</p>
      <p v-if="course.description" class="mt-2 line-clamp-3 max-w-prose whitespace-pre-line break-words text-sm leading-relaxed">{{ course.description }}</p>
      <p v-if="!course.is_active" class="mt-2 w-fit rounded-md bg-accent-400 px-2.5 py-1 text-xs font-medium text-secondary-900">Inactive</p>
    </div>
    <div class="ml-auto flex shrink-0 gap-1">
      <button type="button" class="app-icon-button" title="Edit" :aria-label="`Edit ${course.title}`" @click="$emit('edit')"><AppIcon name="edit" class="!size-4" /></button>
      <button type="button" class="app-icon-button" :title="course.is_active ? 'Make inactive' : 'Make active'" :aria-label="`Make ${course.title} ${course.is_active ? 'inactive' : 'active'}`" @click="$emit('toggle')"><AppIcon :name="course.is_active ? 'archive' : 'undo'" class="!size-4" /></button>
    </div>
  </li>
</template>
