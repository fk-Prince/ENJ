<script setup lang="ts">
import type { OwnClass } from '~/api/types';

/** The grade of each period, for every subject of a term. */
definePageMeta({ layout: 'portal' });
useSeoMeta({ title: 'Grades | ENJ Universal Skills Development Institute' });

const details = ({ teacher, grades }: OwnClass) => {
  const last = grades.map(({ graded_at }) => graded_at ?? '').sort().at(-1);
  return [teacher ?? 'No teacher yet', last && longDate(last)].filter(Boolean).join(', ');
};
/** The steps of the scale with the same meaning together, like "1.25 to 1.75 Very good, from 86.5". */
const scale = [...new Set(GRADES.map(({ meaning }) => meaning))].map((meaning) => {
  const steps = GRADES.filter((step) => step.meaning === meaning);
  const [first, last] = [steps[0]!, steps.at(-1)!];
  return { meaning: last.from ? `${meaning}, from ${last.from}` : meaning, grades: first === last ? first.grade.toFixed(2) : `${first.grade.toFixed(2)} to ${last.grade.toFixed(2)}` };
});
</script>

<template>
  <PortalPage v-slot="{ enrollment }" title="Grades">
    <p v-if="!enrollment.classes.length" class="rounded-lg bg-app-card px-5 py-4 text-app-muted">No subjects yet.</p>
    <div v-else class="grid gap-4 xl:grid-cols-2">
      <PortalCard v-for="item in enrollment.classes" :key="item.uuid" :title="item.course.title" :detail="details(item)">
        <div class="p-4">
          <table class="w-full table-fixed text-left">
            <thead class="bg-app-raised text-xs text-app-muted sm:text-sm">
              <tr><th v-for="one in item.grades" :key="one.period" scope="col" class="px-3 py-2 font-medium first:rounded-l last:rounded-r sm:px-4">{{ one.label }}</th></tr>
            </thead>
            <tbody>
              <tr>
                <td v-for="one in item.grades" :key="one.period" class="px-3 pb-1 pt-3 font-semibold tabular-nums sm:px-4">
                  <span v-if="one.grade !== null" class="text-app-link">{{ periodGrade(one.grade) }}</span>
                  <template v-else><span aria-hidden="true" class="font-normal text-app-muted">-</span><span class="sr-only">No grade yet</span></template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </PortalCard>
    </div>
    <dl v-if="enrollment.program.level === 'college'" class="mt-4 flex flex-wrap items-baseline gap-x-7 gap-y-2 rounded-lg bg-app-card px-5 py-4 text-sm">
      <dt class="font-semibold">Grading system</dt>
      <dd v-for="step in scale" :key="step.meaning"><span class="font-medium tabular-nums">{{ step.grades }}</span> <span class="text-app-muted">{{ step.meaning }}</span></dd>
    </dl>
  </PortalPage>
</template>
