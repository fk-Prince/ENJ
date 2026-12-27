<script setup lang="ts">
import type { DueActivity } from '~/api/types';

const today = useToday();
const user = useUser();
/** Students have what is due in the to-do list below it, so here they only see the day they choose. */
const isStudent = computed(() => user.value?.role === 'student');
const { data, error, refresh } = isStudent.value ? useToHandIn() : useApi<DueActivity[]>('/api/activities');
/** Earliest first. */
const items = computed(() => (data.value ?? []).map((item) => ({
  id: dueKey(item),
  title: item.title,
  course: item.course?.title ?? '',
  code: isStudent.value ? '' : item.class?.code ?? '',
  date: schoolDate(item.due_at),
  to: coursePath(item.course?.uuid, item.uuid, isStudent.value ? undefined : item.class?.uuid),
})));
const month = ref(firstOfMonth(today.value));
const selected = ref('');

const shown = computed(() =>
  selected.value ? items.value.filter((item) => item.date === selected.value) : items.value.slice(0, 4),
);
const heading = computed(() => {
  if (!selected.value) return 'Due soon';
  return selected.value === today.value ? 'Due today' : `Due ${relativeDay(selected.value, today.value)}`;
});
</script>

<template>
  <section aria-label="Calendar" class="app-card">
    <AppMonthPicker v-model:month="month" :selected="selected" :due="items.map((item) => item.date)" @select="selected = selected === $event ? '' : $event" />

    <div class="mt-4 border-t border-app-line pt-4">
      <template v-if="selected || !isStudent">
      <div class="flex min-h-8 items-center justify-between gap-3">
        <h3 class="text-sm font-semibold">{{ heading }}</h3>
        <button v-if="selected" type="button" class="-my-2 min-h-11 text-sm font-medium text-app-link underline-offset-4 hover:underline" @click="selected = ''">{{ isStudent ? 'Close' : 'Show all' }}</button>
      </div>
      <AppLoad :data="data" :error="error" what="assignments" @retry="refresh()">
      <ul v-if="shown.length" class="mt-1">
        <li v-for="item in shown" :key="item.id">
          <NuxtLink :to="item.to" class="group -mx-2 block rounded-lg px-2 py-2.5 text-sm transition-colors hover:bg-app-raised">
          <span class="block font-medium">{{ item.title }}</span>
          <span class="mt-0.5 flex justify-between gap-3 text-app-muted">
            <span class="flex min-w-0"><span class="truncate">{{ item.course }}</span><span v-if="item.code" class="shrink-0 whitespace-pre"> - {{ item.code }}</span></span>
            <span class="shrink-0" :class="item.date === today ? 'font-medium text-app-ink' : ''">{{ relativeDay(item.date, today) }}</span>
          </span>
          </NuxtLink>
        </li>
      </ul>
      <p v-else class="py-2.5 text-sm text-app-muted">{{ selected ? 'Nothing is due on this day.' : 'Nothing is due.' }}</p>
      </AppLoad>
      </template>
      <NuxtLink to="/calendar" class="-mb-2 flex min-h-11 items-center justify-between gap-3 text-sm font-medium text-app-link underline-offset-4 hover:underline">View calendar<AppIcon name="right" class="!size-4" /></NuxtLink>
    </div>
  </section>
</template>
