<script setup lang="ts">
import type { ClassSchedule } from '~/api/types';

/** The days, time and room of one class, easy to find in a list. */
const props = defineProps<{ schedules: ClassSchedule[]; /** Instead of "No schedule yet". */ none?: string }>();
const groups = computed(() => scheduleGroups(props.schedules));
</script>

<template>
  <span class="block min-w-0 space-y-1 break-words">
    <span v-for="{ when, room } in groups" :key="when + room" class="block"><span class="block font-medium tabular-nums">{{ when }}</span><span class="block" :class="room ? '' : 'text-app-muted'">{{ room ?? 'No room yet' }}</span></span>
    <span v-if="!groups.length" class="block text-pretty text-app-muted">{{ none || 'No schedule yet' }}</span>
  </span>
</template>
