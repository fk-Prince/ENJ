<script setup lang="ts">
import type { TermEnrollment } from '~/api/types';

/** The enrollments of the list. What isn't finished opens the form where it stopped, the rest its page. */
defineProps<{ enrollments: TermEnrollment[]; showTerm: boolean; showSchool: boolean }>();
defineEmits<{ remove: [enrollment: TermEnrollment] }>();

const today = useToday();
const day = (date: string) => formatDate(date, { month: 'short', day: 'numeric', year: 'numeric' });

const pathOf = (item: TermEnrollment) => (item.can_change ? enrollmentEditPath(item.uuid) : enrollmentPath(item.uuid));
/** "2026-00012, Old student", "New, Transferee" or only "New student". */
const who = (item: TermEnrollment) => [item.student?.student_number ?? (item.student_type === 'new' ? '' : 'New'), studentTypeLabel(item.student_type)].filter(Boolean).join(', ');
const year = (item: TermEnrollment) => yearLevelText(item.program.level, item.year_level);
const section = (item: TermEnrollment) => (item.academic_status === 'irregular' ? 'Irregular' : item.section && `Section ${item.section}`);
const isOverdue = (item: TermEnrollment) => !!item.to_follow_due && item.to_follow_due < today.value;
const due = (item: TermEnrollment) => {
  if (!item.to_follow_due) return '';
  if (isOverdue(item)) return `, overdue since ${day(item.to_follow_due)}`;
  return `, ${item.to_follow_count > 1 ? 'first ' : ''}due ${day(item.to_follow_due)}`;
};
const changed = (time: string) => (schoolDate(time) === today.value ? `today at ${schoolTime(time)}` : day(schoolDate(time)));
</script>

<template>
  <ul class="divide-y divide-app-line overflow-hidden rounded-xl bg-app-card">
    <li v-for="item in enrollments" :key="item.uuid" class="flex items-center transition-colors hover:bg-app-raised">
      <NuxtLink :to="pathOf(item)" class="grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 gap-y-0.5 py-3 pl-4 pr-1 text-sm focus-visible:-outline-offset-4 sm:py-3.5 sm:pl-6 sm:pr-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)_minmax(0,5fr)] lg:gap-x-6">
        <span class="min-w-0">
          <span class="block break-words text-base font-semibold" :class="item.name ? '' : 'italic text-app-muted'">{{ item.name || 'No name yet' }}</span>
          <span class="block break-words text-app-muted">{{ who(item) }}</span>
        </span>
        <span class="min-w-0 break-words max-lg:order-last max-lg:col-span-full">
          <!-- A phone only has room for the code of the program. -->
          <span class="lg:block"><span class="lg:hidden">{{ item.program.code }}</span><span class="max-lg:hidden">{{ item.program.name }}</span><template v-if="year(item)">, {{ year(item) }}</template></span><span v-if="section(item)"><span class="lg:hidden">, </span>{{ section(item) }}</span>
          <span v-if="showTerm || showSchool" class="block text-app-muted">{{ [showTerm && item.term.name, showSchool && item.school.name].filter(Boolean).join(', ') }}</span>
        </span>
        <span class="max-lg:contents">
          <span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-medium" :class="enrollmentStatus(item.status).badge"><span class="sr-only">Status: </span>{{ enrollmentStatus(item.status).label }}</span>
          <span v-if="item.to_follow_count" class="block break-words max-lg:order-last max-lg:col-span-full lg:mt-1" :class="isOverdue(item) ? 'font-medium text-app-danger' : ''">{{ counted(item.to_follow_count, 'document', 'documents') }} to follow{{ due(item) }}</span>
          <span class="block text-app-muted max-lg:order-last max-lg:col-span-full lg:mt-1">Changed {{ changed(item.updated_at) }}</span>
        </span>
      </NuxtLink>
      <span class="flex w-12 shrink-0 justify-center sm:w-16">
        <button v-if="item.can_change" type="button" class="app-icon-button" title="Delete" :aria-label="`Delete the enrollment of ${item.name || 'a student without a name'}`" @click="$emit('remove', item)"><AppIcon name="trash" class="!size-4" /></button>
        <AppIcon v-else name="right" class="pointer-events-none !size-4 text-app-muted" />
      </span>
    </li>
  </ul>
</template>
