<script setup lang="ts">
import type { Activity } from '~/api/types';

/** For teachers and admins, in a list of students: opens the comments of one of them. */
defineProps<{ activity: Activity; student: { uuid: string; name: string }; inClass?: string }>();
const id = useId();
const isOpen = ref(false);
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
      <slot />
      <button type="button" class="app-button ml-auto gap-2" :aria-label="`Comments with ${student.name}`" :aria-expanded="isOpen" :aria-controls="id" @click="isOpen = !isOpen">Comments<AppIcon name="down" class="!size-3.5 transition-transform motion-reduce:transition-none" :class="isOpen ? 'rotate-180' : ''" /></button>
    </div>
    <div :id="id"><CourseComments v-if="isOpen" :activity="activity" :student="student" :in-class="inClass" class="pt-4" /></div>
  </div>
</template>
