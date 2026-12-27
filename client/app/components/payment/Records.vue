<script setup lang="ts">
import type { EnrollmentPayment } from '~/api/types';

/** The list of the cashier: who, for what, and how much is paid or left. */
defineProps<{ enrollments: EnrollmentPayment[]; showTerm: boolean; showSchool: boolean }>();

/** The amount that matters most, and what else there is to know about it. */
const money = (item: EnrollmentPayment): { main: string; more?: string } => {
  const paid = item.paid ? `${peso(item.paid)} paid` : '';
  if (item.covered_by) return { main: 'Nothing to pay', more: `Covered by ${item.covered_by.term}` };
  if (item.left === 0) return { main: 'Fully paid', more: paid };
  if (item.status === 'approved') {
    const fee = feeLeft(item);
    if (!fee) return { main: 'Any amount to enroll', more: paid };
    return { main: `${peso(fee)} to enroll`, more: item.left ? `${peso(item.left)} left in all` : paid };
  }
  if (item.left) return { main: `${peso(item.left)} left`, more: paid };
  return { main: paid || 'Nothing paid', more: item.can_change_plan && planChoices(item).length ? 'Tuition not chosen yet' : '' };
};
const rows = (enrollments: EnrollmentPayment[]) => enrollments.map((item) => ({ item, status: paymentStatus(item.status), money: money(item) }));
</script>

<template>
  <ul class="divide-y divide-app-line overflow-hidden rounded-xl bg-app-card">
    <li v-for="{ item, status, money: amount } in rows(enrollments)" :key="item.uuid">
      <NuxtLink :to="paymentPath(item.uuid)" class="flex items-center gap-4 px-4 py-3 text-sm transition-colors hover:bg-app-raised focus-visible:-outline-offset-4 sm:px-6 sm:py-3.5">
        <span class="grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 gap-y-1 lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)_minmax(0,5fr)] lg:gap-x-6">
          <span class="min-w-0">
            <span class="block break-words text-base font-semibold">{{ item.name }}</span>
            <span class="block break-words text-app-muted">{{ [item.student_number, studentTypeLabel(item.student_type)].filter(Boolean).join(', ') }}</span>
          </span>
          <span class="min-w-0 break-words max-lg:order-last max-lg:col-span-full">
            <span class="block"><span class="lg:hidden">{{ item.program.code }}</span><span class="max-lg:hidden">{{ item.program.name }}</span><template v-if="yearLevelText(item.program.level, item.year_level)">, {{ yearLevelText(item.program.level, item.year_level) }}</template></span>
            <span v-if="showTerm || showSchool" class="block text-app-muted">{{ [showTerm && item.term.name, showSchool && item.school.name].filter(Boolean).join(', ') }}</span>
          </span>
          <span class="max-w-36 max-lg:text-right lg:max-w-none">
            <span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-medium" :class="status.badge"><span class="sr-only">Status: </span>{{ status.label }}</span>
            <span class="mt-1 block font-medium tabular-nums">{{ amount.main }}</span>
            <span v-if="amount.more" class="block break-words tabular-nums text-app-muted">{{ amount.more }}</span>
          </span>
        </span>
        <AppIcon name="right" class="!size-4 text-app-muted" />
      </NuxtLink>
    </li>
  </ul>
</template>
