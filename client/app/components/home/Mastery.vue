<script setup lang="ts">
import type { Mastery } from '~/api/types';

const { data, error, refresh } = useApi<Mastery[]>('/api/mastery');
</script>

<template>
  <HomeWidget title="Mastery" icon="chart" :count="data?.length">
    <AppLoad :data="data" :error="error" what="your scores" @retry="refresh()">
      <p v-if="!data?.length" class="py-2 text-sm text-app-muted">Your average score per course shows here after a teacher grades your first activity.</p>
      <ul v-else class="divide-y divide-app-line text-sm">
        <li v-for="item in data" :key="item.course.uuid" class="flex items-center gap-3 py-2.5">
          <CourseCover :course="item.course" class="size-10 shrink-0 rounded-lg" />
          <span class="min-w-0 flex-1"><span class="block font-medium">{{ item.course.title }}</span><span class="block text-app-muted">{{ item.graded_count }} graded</span></span>
          <span class="font-semibold tabular-nums">{{ item.percent }}%</span>
        </li>
      </ul>
    </AppLoad>
  </HomeWidget>
</template>
