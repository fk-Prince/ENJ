<script setup lang="ts">
import type { CourseDetails } from '~/api/types';

/** Everything with a score in one course. Students see their own results, others those of the class. */
const props = defineProps<{ course: CourseDetails; canManage: boolean }>();
defineEmits<{ add: [] }>();

/** After every date. */
const LAST = 'none';
const isStudent = computed(() => useUser().value?.role === 'student');
const items = computed(() => props.course.activities.filter(hasScore).sort((a, b) => (a.due_at ?? LAST).localeCompare(b.due_at ?? LAST)));
const graded = computed(() => items.value.filter((item) => scorePercent(item) !== null));
const average = computed(() => averageScore(items.value));
/** Only what the class got counts. */
const given = computed(() => items.value.filter((item) => item.given_at).length);
const share = computed(() => (100 / given.value).toFixed(1).replace('.0', ''));
const moduleOf = (uuid?: string) => props.course.lessons.find((module) => module.uuid === uuid);

type View = 'all' | 'analytics' | 'scale';
const view = ref<View>('all');
const VIEWS = computed<{ id: View; label: string; count?: number }[]>(() => [{ id: 'all', label: 'All', count: items.value.length }, { id: 'analytics', label: 'Analytics' }, { id: 'scale', label: 'Grading scale' }]);
const day = (time: string) => formatDate(schoolDate(time), { month: 'short', day: 'numeric' });
const range = (index: number) => (index ? `${GRADES[index]!.from.toFixed(2)} to ${(GRADES[index - 1]!.from - 0.01).toFixed(2)}%` : `${GRADES[0]!.from.toFixed(2)} to 100%`);
</script>

<template>
  <section aria-labelledby="assignments-title">
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-4 gap-y-2">
      <h2 id="assignments-title" class="text-lg font-semibold">Assignments</h2>
      <button v-if="canManage && course.lessons.length" type="button" class="app-button gap-2" @click="$emit('add')"><AppIcon name="plus" class="!size-4" />Add assignment</button>
    </div>
    <AppPillTabs v-model="view" :tabs="VIEWS" label="Parts of assignments" panel="assignments-part" class="mt-3" />

    <div id="assignments-part" role="tabpanel" :aria-labelledby="`tab-${view}`" class="mt-4 rounded-xl bg-app-card p-2 sm:p-5">
      <table v-if="view === 'scale'" class="w-full text-left text-[0.9375rem]">
        <caption class="sr-only">Which score gives which grade</caption>
        <thead class="text-xs"><tr class="[&>th]:bg-app-bg [&>th]:px-3 [&>th]:py-3 [&>th]:font-semibold sm:[&>th]:px-5"><th scope="col" class="rounded-l-lg">Grade</th><th scope="col">Score</th><th scope="col" class="rounded-r-lg">Meaning</th></tr></thead>
        <tbody class="divide-y divide-app-line"><tr v-for="(step, index) in GRADES" :key="step.grade" class="[&>*]:px-3 [&>*]:py-3.5 sm:[&>*]:px-5"><th scope="row" class="font-semibold tabular-nums">{{ step.grade.toFixed(2) }}</th><td class="tabular-nums">{{ range(index) }}</td><td>{{ step.meaning }}</td></tr></tbody>
      </table>

      <p v-else-if="!items.length" class="p-3 text-app-muted sm:p-0">{{ canManage && !course.lessons.length ? 'No modules yet. Assignments go in a module, so add one first.' : canManage ? 'No assignments yet. Use Add assignment to make the first one.' : 'No assignments yet.' }}</p>

      <div v-else-if="view === 'analytics'" class="p-3 sm:p-0">
        <p v-if="average === null" class="text-app-muted">The scores show here after the first assignment is graded.</p>
        <template v-else>
          <p>{{ isStudent ? 'Your average is' : 'The average of this class is' }} <strong class="font-semibold">{{ Math.round(average) }}%, grade {{ gradeText(average) }}</strong>, from {{ graded.length }} of {{ items.length }} {{ items.length === 1 ? 'assignment' : 'assignments' }}.</p>
          <ul class="mt-6 space-y-5">
            <li v-for="item in graded" :key="item.uuid">
              <p class="flex items-baseline justify-between gap-4 text-[0.9375rem]"><NuxtLink :to="courseLink(course, item.uuid)" class="min-w-0 break-words font-medium underline-offset-4 hover:underline">{{ sectionTitle(course, item) }}</NuxtLink><span class="shrink-0 tabular-nums"><strong class="font-semibold">{{ Math.round(scorePercent(item)!) }}%</strong><span class="ml-3 text-app-muted">{{ gradeText(scorePercent(item)) }}</span></span></p>
              <span class="mt-2 block h-2 overflow-hidden rounded-full bg-app-line" aria-hidden="true"><span class="block h-full rounded-full bg-primary-400" :style="{ width: `${Math.min(scorePercent(item)!, 100)}%` }" /></span>
            </li>
          </ul>
        </template>
      </div>

      <table v-else class="w-full table-fixed text-left text-[0.9375rem]">
        <caption class="sr-only">Assignments, earliest due date first</caption>
        <thead class="text-xs">
          <tr class="[&>th]:bg-app-bg [&>th]:py-3 [&>th]:font-semibold">
            <th scope="col" class="rounded-l-lg px-3 sm:px-5">Assignment</th>
            <th scope="col" class="hidden w-20 px-2 lg:table-cell">Start</th>
            <th scope="col" class="hidden w-20 px-2 sm:table-cell">Due</th>
            <th scope="col" class="hidden w-20 px-2 text-center lg:table-cell">% of overall</th>
            <th scope="col" class="hidden w-24 px-2 text-center sm:table-cell">Submitted</th>
            <th scope="col" class="hidden w-20 px-2 text-center lg:table-cell">Graded</th>
            <th scope="col" class="w-20 px-2 text-center max-sm:rounded-r-lg">{{ isStudent ? 'Score' : 'Average' }}</th>
            <th scope="col" class="hidden w-16 rounded-r-lg px-2 text-center sm:table-cell">Grade</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-app-line">
          <tr v-for="item in items" :key="item.uuid" class="relative transition-colors hover:bg-app-raised">
            <td class="px-3 py-3 sm:px-5">
              <NuxtLink :to="courseLink(course, item.uuid)" :title="activityType(item.type).label" class="flex min-h-12 items-center gap-4 font-medium after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:outline focus-visible:after:outline-[3px] focus-visible:after:-outline-offset-4 focus-visible:after:outline-accent-500">
                <AppIcon :name="activityType(item.type).icon" class="text-app-muted" />
                <span class="min-w-0"><span class="block break-words">{{ sectionTitle(course, item) }}<span v-if="!item.given_at" class="ml-3 whitespace-nowrap rounded-full bg-app-raised px-2.5 py-1 align-middle text-xs font-medium text-app-muted">Not given yet</span></span><span class="mt-0.5 block break-words text-sm font-normal text-app-muted">{{ moduleOf(item.lesson_uuid)?.title }}<span class="sm:hidden">{{ item.due_at ? `, due ${day(item.due_at)}` : ', no due date' }}</span></span></span>
              </NuxtLink>
            </td>
            <td class="hidden px-2 lg:table-cell"><template v-if="item.given_at"><span class="block">{{ day(item.given_at) }}</span><span class="block text-xs text-app-muted">{{ schoolTime(item.given_at) }}</span></template></td>
            <td class="hidden px-2 sm:table-cell"><template v-if="item.due_at"><span class="block">{{ day(item.due_at) }}</span><span class="block text-xs text-app-muted">{{ schoolTime(item.due_at) }}</span></template></td>
            <td class="hidden px-2 text-center tabular-nums lg:table-cell">{{ item.given_at ? share : '' }}</td>
            <template v-if="isStudent">
              <td class="hidden px-2 sm:table-cell"><AppIcon v-if="item.submission" name="check" class="mx-auto text-app-link" /><span class="sr-only">{{ item.submission ? 'Yes' : 'Not yet' }}</span></td>
              <td class="hidden px-2 lg:table-cell"><AppIcon v-if="item.submission?.graded_at" name="check" class="mx-auto text-app-link" /><span class="sr-only">{{ item.submission?.graded_at ? 'Yes' : 'Not yet' }}</span></td>
            </template>
            <template v-else>
              <td class="hidden px-2 text-center tabular-nums sm:table-cell">{{ item.submissions_count }}</td>
              <td class="hidden px-2 text-center tabular-nums lg:table-cell">{{ item.graded_count }}</td>
            </template>
            <td class="px-2 text-center tabular-nums"><template v-if="scorePercent(item) !== null"><span class="block">{{ isStudent ? scoreText(item) : `${Math.round(item.score_avg! * 10) / 10}/${item.max_score}` }}</span><span class="block text-xs text-app-muted">{{ Math.round(scorePercent(item)!) }}%</span></template></td>
            <td class="hidden px-2 text-center tabular-nums sm:table-cell">{{ gradeText(scorePercent(item)) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
