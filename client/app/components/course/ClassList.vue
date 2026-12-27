<script setup lang="ts">
import type { CourseClass } from '~/api/types';

/** The first page of a course for teachers and admins. A class code opens the modules and students of that class. */
const props = defineProps<{ course: string; classes: CourseClass[]; isAdmin: boolean }>();
defineEmits<{ add: []; edit: [item: CourseClass]; remove: [item: CourseClass] }>();

const terms = computed(() => classesByTerm(props.classes));
/** Closed terms are folded, unless there is nothing newer. */
const isFolded = (index: number) => index > 0 && !terms.value[index]!.term.is_open;
</script>

<template>
  <section aria-labelledby="classes-title">
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-4 gap-y-2">
      <h2 id="classes-title" class="text-lg font-semibold">Classes</h2>
      <button v-if="isAdmin" type="button" class="app-button gap-2" @click="$emit('add')"><AppIcon name="plus" class="!size-4" />Add class</button>
    </div>
    <component :is="isFolded(index) ? 'details' : 'div'" v-for="({ term, classes: list }, index) in terms" :key="term.uuid" class="group mt-3">
      <component :is="isFolded(index) ? 'summary' : 'div'" class="flex min-h-11 list-none flex-wrap items-center gap-x-3 [&::-webkit-details-marker]:hidden" :class="isFolded(index) ? 'cursor-pointer text-app-muted hover:text-app-ink' : ''">
        <h3 class="min-w-0 break-words font-medium">{{ term.name }}</h3>
        <span v-if="!term.is_open" class="rounded-full bg-app-raised px-2.5 py-0.5 text-xs font-medium text-app-muted">Closed</span>
        <span v-if="isFolded(index)" class="ml-auto flex items-center gap-2 text-sm">{{ counted(list.length, 'class', 'classes') }}<AppIcon name="down" class="!size-3.5 transition-transform duration-200 group-open:rotate-180 motion-reduce:transition-none" /></span>
      </component>
      <ul class="mt-2 space-y-3">
        <li v-for="item in list" :key="item.uuid" class="relative flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl bg-app-card p-5 transition-colors hover:bg-app-raised">
          <div class="min-w-0 flex-1 basis-56">
            <h4 class="break-words text-xl font-semibold leading-snug"><NuxtLink :to="coursePath(course, undefined, item.uuid)" class="after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none focus-visible:after:outline focus-visible:after:outline-[3px] focus-visible:after:-outline-offset-4 focus-visible:after:outline-accent-500">{{ item.code }}</NuxtLink></h4>
            <p class="mt-1 break-words text-sm text-app-muted">{{ [item.teacher?.name ?? 'No teacher yet', classSize(item)].join(', ') }}<CourseFullBadge v-if="isClassFull(item)" class="ml-2" /></p>
            <p v-if="isAdmin || item.schedules?.length" class="mt-0.5 break-words text-sm text-app-muted">{{ scheduleText(item.schedules) }}</p>
          </div>
          <div v-if="isAdmin" class="relative z-10 flex gap-1">
            <button type="button" class="app-icon-button" title="Edit" :aria-label="`Edit class ${item.code}`" @click="$emit('edit', item)"><AppIcon name="edit" class="!size-4" /></button>
            <button type="button" class="app-icon-button" title="Remove" :aria-label="`Remove class ${item.code}`" @click="$emit('remove', item)"><AppIcon name="trash" class="!size-4" /></button>
          </div>
          <AppIcon name="right" class="!size-4 shrink-0 text-app-muted max-sm:hidden" />
        </li>
      </ul>
    </component>
    <p v-if="!classes.length" class="app-card mt-4 text-app-muted">{{ isAdmin ? 'No classes yet. Each class has its own class code, teacher and students. Use Add class to make the first one.' : 'You have no class in this course. An admin can give you one.' }}</p>
  </section>
</template>
