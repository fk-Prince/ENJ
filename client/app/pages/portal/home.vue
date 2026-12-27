<script setup lang="ts">
import type { Announcement } from '~/api/types';

/** The first page of the student portal: the newest grade, the classes of today and the news. */
definePageMeta({ layout: 'portal' });
useSeoMeta({ title: 'Student portal | ENJ Universal Skills Development Institute' });

const { enrollments, today, error, refresh } = usePortal();
const { data: news, error: newsError, refresh: loadNews } = useApi<Announcement[]>('/api/announcements');

const grade = computed(() => latestGrade(enrollments.value ?? []));
const classes = computed(() => (enrollments.value ?? []).filter(({ term }) => term.starts_on <= today.value && today.value <= term.ends_on).flatMap((item) => item.classes));
/** There are no classes on a Sunday, which is day 0. */
const times = computed(() => (weekday(today.value) ? classTimes(classes.value, weekday(today.value)) : []));
const free = computed(() => {
  const next = nextClassDay(enrollments.value ?? [], today.value);
  return `No classes today.${next ? ` The next ones are on ${formatDate(next, { weekday: 'long', month: 'long', day: 'numeric' })}.` : ''}`;
});
const latest = computed(() => news.value?.[0]);
</script>

<template>
  <div class="grid items-start gap-4 xl:grid-cols-2">
    <h1 class="sr-only">Home</h1>
    <div class="min-w-0">
      <AppLoad :data="enrollments" :error="error" what="your grades and classes" @retry="refresh()">
        <div class="space-y-4">
          <PortalCard title="Latest grade" :detail="grade && `Entered on ${longDate(grade.graded_at)}`" :more="{ to: '/portal/grades', label: 'View all', about: 'View all grades' }">
            <div v-if="grade" class="flex items-start justify-between gap-6 px-5 py-4">
              <div class="min-w-0">
                <p class="break-words text-lg font-medium leading-snug">{{ grade.title }}</p>
                <p class="mt-1 break-words text-sm text-app-muted">{{ grade.teacher ?? 'No teacher yet' }}</p>
              </div>
              <p class="shrink-0 text-right"><span class="block text-xl font-semibold tabular-nums text-app-link">{{ periodGrade(grade.grade) }}</span><span class="text-sm text-app-muted">{{ grade.label }}</span></p>
            </div>
            <p v-else class="px-5 py-4 text-sm text-app-muted">No grades yet.</p>
          </PortalCard>
          <PortalCard title="Classes today" :detail="formatDate(today, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })" :more="{ to: '/portal/schedule', label: 'View all', about: 'View all classes' }">
            <PortalTimes :times="times" :empty="free" />
          </PortalCard>
        </div>
      </AppLoad>
    </div>
    <PortalCard title="Latest news" :more="{ to: '/portal/news', label: 'More news' }">
      <div class="px-5 py-4">
        <AppLoad :data="news" :error="newsError" what="the news" @retry="loadNews()">
          <article v-if="latest">
            <h3 class="break-words text-lg font-medium leading-snug">{{ latest.title }}</h3>
            <p class="mt-1 text-sm text-app-muted">{{ longDate(latest.published_at) }}</p>
            <p class="mt-3 line-clamp-[10] max-w-[75ch] whitespace-pre-line break-words leading-relaxed">{{ latest.body }}</p>
          </article>
          <p v-else class="text-sm text-app-muted">No news yet.</p>
        </AppLoad>
      </div>
    </PortalCard>
  </div>
</template>
