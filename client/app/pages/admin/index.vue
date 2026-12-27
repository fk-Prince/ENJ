<script setup lang="ts">
import type { AdminSummary, EnrollmentStatus } from '~/api/types';

definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Dashboard | ENJ Universal Skills Development Institute' });

const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
const { hasMany } = useSchools();
const { data, error, refresh } = useApi<AdminSummary>('/api/admin/summary', !hasPlainUi(user.value?.role));
/** How many enrollments wait for approval, and how many are paid. Without an answer the rest of the page still works. */
const { data: waitingCounts, status: countStatus } = useAsyncData('enrollment-counts', async () =>
  (await apiRequest<{ meta: { counts: Record<EnrollmentStatus, number> } }>('/api/term-enrollments', 'GET', { status: 'pending' })).meta.counts, { lazy: true, immediate: !hasPlainUi(user.value?.role) });
const isCounted = computed(() => ['success', 'error'].includes(countStatus.value));

/** What needs attention. Everyone only sees what they can do something about. */
const tasks = computed(() => {
  const summary = data.value;
  if (!summary) return [];
  const { term, schools_count, classes_count, students_without_class: students, classes_without_teacher: classes } = summary;
  return [
    { when: user.value?.role === 'super_admin' && !schools_count, title: 'Add your school', text: 'Students, teachers and classes all belong to a school.', to: '/admin/schools/new' },
    { when: isAdmin.value && !term, title: 'Add a term', text: 'No term is open. Classes need one, like a school year or a semester.', to: '/admin/terms' },
    { when: isAdmin.value && term && !classes_count, title: 'Add the classes of this term', text: `${term?.name} has no classes yet, so nobody can be enrolled.`, to: '/admin/classes' },
    { when: waitingCounts.value?.paid, title: `Enroll ${counted(waitingCounts.value?.paid ?? 0, 'student', 'students')} who paid`, text: 'Check the payment, section and timetable, then enroll them.', to: '/admin/enrollment?status=paid&term=all' },
    { when: waitingCounts.value?.pending, title: `Approve ${counted(waitingCounts.value?.pending ?? 0, 'enrollment', 'enrollments')}`, text: 'Once approved, the student can pay at the cashier.', to: '/admin/enrollment?status=pending&term=all' },
    { when: term && classes_count && students, title: `Put ${counted(students, 'student', 'students')} in classes`, text: `Not in any class in ${term?.name}.${hasMany.value ? ' Choose their school there first.' : ''}`, to: '/admin/enrollment/classes?without=1' },
    { when: isAdmin.value && term && classes, title: `Choose a teacher for ${counted(classes, 'class', 'classes')}`, text: 'Without a teacher, only admins can grade the work of these classes.', to: '/admin/classes?without_teacher=1' },
  ].filter((task) => task.when);
});
/** Registrars can't add terms or classes themselves. */
const waiting = computed(() => {
  if (isAdmin.value || !data.value) return '';
  if (!data.value.term) return 'No term is open. You can enroll students once an admin adds one.';
  return data.value.classes_count ? '' : `${data.value.term.name} has no classes yet. You can enroll students once an admin adds them.`;
});
const totals = computed(() => (data.value
  ? [
      { label: 'Courses', count: data.value.courses_count },
      { label: 'Classes', count: data.value.classes_count },
      { label: 'Students', count: data.value.students_count },
    ]
  : []));
</script>

<template>
  <div>
    <h1 class="flex min-h-11 items-center text-2xl font-semibold">Dashboard</h1>

    <AppLoad v-if="!hasPlainUi(user?.role)" :data="isCounted && data" :error="error" what="the dashboard" class="mt-6" @retry="refresh()">
      <div v-if="data" class="mt-6 grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_21rem]">
        <section aria-labelledby="tasks-title" class="overflow-hidden rounded-xl bg-app-card">
          <h2 id="tasks-title" class="px-5 pb-3 pt-5 font-semibold sm:px-6">Needs your attention</h2>
          <ul v-if="tasks.length" class="divide-y divide-app-line border-t border-app-line">
            <li v-for="task in tasks" :key="task.to">
              <NuxtLink :to="task.to" class="flex min-h-16 items-center gap-4 px-5 py-3.5 transition-colors hover:bg-app-raised focus-visible:-outline-offset-4 sm:px-6">
                <span class="min-w-0 flex-1">
                  <span class="block font-medium">{{ task.title }}</span>
                  <span class="mt-0.5 block text-pretty text-sm text-app-muted">{{ task.text }}</span>
                </span>
                <AppIcon name="right" class="!size-4 text-app-muted" />
              </NuxtLink>
            </li>
          </ul>
          <p v-else class="flex items-center gap-3 border-t border-app-line px-5 py-6 text-app-muted sm:px-6">
            <AppIcon :name="waiting ? 'clock' : 'check'" class="text-app-link" />{{ waiting || 'All done. There is nothing you need to do right now.' }}
          </p>
        </section>

        <section v-if="data.term" aria-labelledby="term-title" class="app-card sm:px-6">
          <h2 id="term-title" class="break-words font-semibold">{{ data.term.name }}</h2>
          <p class="mt-0.5 text-sm text-app-muted">{{ dateRange(data.term.starts_on, data.term.ends_on) }}</p>
          <dl class="mt-3 divide-y divide-app-line text-sm">
            <div v-for="total in totals" :key="total.label" class="flex justify-between gap-4 py-2.5"><dt class="text-app-muted">{{ total.label }}</dt><dd class="font-medium tabular-nums">{{ total.count.toLocaleString('en-US') }}</dd></div>
          </dl>
        </section>
      </div>
    </AppLoad>
  </div>
</template>
