<script setup lang="ts">
import type { AdminKpis } from '~/api/types';

/** How the schools of this admin are doing together in the term of now. */
const user = useUser();
const { data, error, refresh } = useApi<AdminKpis>('/api/admin/kpis');

const number = (value: number) => value.toLocaleString('en-US');
const percent = (value: number | null) => (value === null ? 'None yet' : `${value}%`);
const items = computed(() => {
  const kpis = data.value;
  if (!kpis) return [];
  return [
    { label: 'Students enrolled', value: number(kpis.enrolled_count), note: `of ${counted(kpis.students_count, 'student', 'students')}` },
    { label: 'Submitted on time', value: percent(kpis.on_time_percent), note: kpis.due_count ? `${number(kpis.on_time_count)} of ${number(kpis.due_count)} due so far` : 'Nothing was due so far' },
    { label: 'Average score', value: percent(kpis.average_score), note: kpis.graded_count ? `from ${counted(kpis.graded_count, 'grade', 'grades')}` : 'Nothing is graded so far' },
    { label: 'Waiting for a grade', value: number(kpis.waiting_count), note: kpis.waiting_count ? 'submitted, not graded' : kpis.graded_count ? 'Everything is graded' : 'Nothing is submitted so far' },
  ];
});
</script>

<template>
  <section aria-labelledby="kpis-title" class="app-card sm:px-6">
    <h2 id="kpis-title" class="break-words font-semibold">{{ (user && branchesLabel(user)) || 'Your school' }}</h2>
    <AppLoad :data="data" :error="error" what="the numbers" @retry="refresh()">
      <template v-if="data">
        <template v-if="data.term">
          <p class="mt-0.5 text-sm text-app-muted">{{ data.term.name }}</p>
          <dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-5 lg:grid-cols-4">
            <div v-for="item in items" :key="item.label" class="flex min-w-0 flex-col">
              <dt class="text-sm text-app-muted">{{ item.label }}</dt>
              <dd class="mt-1 text-xl font-semibold">{{ item.value }}</dd>
              <dd class="mt-0.5 text-pretty text-sm text-app-muted">{{ item.note }}</dd>
            </div>
          </dl>
        </template>
        <p v-else class="mt-2 text-app-muted">No term is open, so there is nothing to count yet. <NuxtLink to="/admin/terms" class="font-medium text-app-link underline underline-offset-4">Add a term</NuxtLink></p>
      </template>
    </AppLoad>
  </section>
</template>
