<script setup lang="ts">
import type { Program } from '~/api/types';

defineProps<{ program: Program }>();
defineEmits<{ /** Makes it inactive, or active again. */ toggle: [] }>();
</script>

<template>
  <!-- The whole card opens the program, except the buttons. -->
  <article class="relative flex flex-col rounded-xl bg-app-card p-5 transition-colors hover:bg-app-raised/60">
    <div class="flex items-start justify-between gap-3">
      <p class="min-w-0 break-words rounded-lg px-3 py-1.5 text-sm font-semibold" :class="program.is_active ? 'bg-secondary-700 text-white' : 'bg-app-raised text-app-muted'">{{ program.code }}</p>
      <div class="relative z-10 -mr-2 -mt-1.5 flex gap-1">
        <NuxtLink :to="programPath(program.uuid, 'edit')" class="app-icon-button" title="Edit" :aria-label="`Edit ${program.name}`"><AppIcon name="edit" class="!size-4" /></NuxtLink>
        <button type="button" class="app-icon-button" :title="program.is_active ? 'Make inactive' : 'Make active'" :aria-label="`Make ${program.name} ${program.is_active ? 'inactive' : 'active'}`" @click="$emit('toggle')"><AppIcon :name="program.is_active ? 'archive' : 'undo'" class="!size-4" /></button>
      </div>
    </div>
    <h2 class="mt-3 break-words text-lg font-semibold leading-snug">
      <NuxtLink :to="programPath(program.uuid)" class="after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none focus-visible:after:outline focus-visible:after:outline-[3px] focus-visible:after:-outline-offset-4 focus-visible:after:outline-accent-500">{{ program.name }}</NuxtLink>
    </h2>
    <ProgramFacts :program="program" class="mt-3" />
    <p v-if="program.description" class="mt-4 line-clamp-3 break-words text-sm leading-relaxed text-app-muted">{{ program.description }}</p>
    <!-- At the bottom, so cards next to each other line up. -->
    <div class="mt-auto pt-5">
      <p class="flex items-center gap-2.5 border-t border-app-line pt-4 text-sm font-medium"><AppIcon name="book" class="!size-4 text-app-link" />{{ program.courses_count ? counted(program.courses_count, 'course', 'courses') : 'No courses yet' }}<AppIcon name="right" class="ml-auto !size-3.5 text-app-muted" /></p>
    </div>
  </article>
</template>
