<script setup lang="ts">
import type { CourseBrief } from '~/api/types';

defineProps<{ course: CourseBrief }>();
</script>

<template>
  <img v-if="course.cover_url" :src="course.cover_url" alt="" width="960" height="640" loading="lazy" class="object-cover" />
  <span v-else class="grid place-items-center bg-secondary-700 text-secondary-200"><AppIcon name="book" class="!size-2/5 max-h-10 max-w-10" /></span>
</template>
