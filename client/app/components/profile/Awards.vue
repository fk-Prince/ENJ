<script setup lang="ts">
import type { Award } from '~/api/types';

defineProps<{ awards: Award[]; isMe: boolean }>();
</script>

<template>
  <ul v-if="awards.length" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
    <li v-for="award in awards" :key="award.uuid" class="app-card flex gap-4">
      <span class="grid size-12 shrink-0 place-items-center rounded-full bg-accent-500 text-secondary-900"><AppIcon name="award" /></span>
      <div class="min-w-0">
        <h2 class="break-words font-semibold">{{ award.title }}</h2>
        <p v-if="award.description" class="mt-1 break-words text-sm">{{ award.description }}</p>
        <p class="mt-2 text-sm text-app-muted"><template v-if="award.course">{{ award.course.title }}, </template>{{ longDate(award.created_at) }}</p>
      </div>
    </li>
  </ul>
  <p v-else class="text-app-muted">{{ isMe ? 'No awards yet. The ones you receive show up here.' : 'No awards yet.' }}</p>
</template>
