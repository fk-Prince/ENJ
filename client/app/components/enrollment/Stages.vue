<script setup lang="ts">
import type { TermEnrollment } from '~/api/types';

/** Pending, Approved, Paid, Enrolled: how far it is, who did it and when. */
const props = defineProps<{ enrollment: TermEnrollment }>();

const stages = computed(() => {
  const { status, submitted_at, approved_at, paid_at, enrolled_at, created_by, approved_by, enrolled_by, enrollment_fee, covered_by } = props.enrollment;
  // Who received the payment that reached the enrollment fee. The tuition can come later, from someone else.
  let sum = 0;
  const receiver = validPayments(props.enrollment.payments).find(({ amount }) => {
    sum += amount;
    return sum >= (enrollment_fee ?? 0);
  })?.received_by;
  const isFree = enrollment_fee === 0;
  // After it was returned it starts again.
  const reached = ['pending', 'approved', 'paid', 'enrolled'].indexOf(status);
  return [
    { label: 'Pending', time: submitted_at, by: created_by && `filled in by ${created_by}` },
    { label: 'Approved', time: approved_at, by: approved_by && `by ${approved_by}` },
    { label: 'Paid', time: isFree ? null : paid_at, by: covered_by ? `Covered by ${covered_by.term}` : isFree ? 'No enrollment fee needed' : receiver && `received by ${receiver}` },
    { label: 'Enrolled', time: enrolled_at, by: enrolled_by && `by ${enrolled_by}` },
  ].map(({ label, time, by }, index) => ({
    label,
    isDone: index <= reached,
    isCurrent: index === reached,
    detail: index > reached ? (status === 'approved' && label === 'Paid' ? 'Waiting for the cashier' : 'Not yet') : [time && `${longDate(time)} at ${schoolTime(time)}`, by].filter(Boolean).join(', '),
  }));
});
</script>

<template>
  <ol aria-label="Progress" class="grid gap-x-3 gap-y-4 sm:grid-cols-2 lg:grid-cols-4">
    <li v-for="stage in stages" :key="stage.label" :aria-current="stage.isCurrent ? 'step' : undefined" class="min-w-0">
      <span aria-hidden="true" class="block h-1.5 rounded-full" :class="stage.isDone ? 'bg-primary-500' : 'bg-app-line'" />
      <p class="mt-2 flex items-center gap-1.5 text-sm" :class="stage.isDone ? 'font-semibold' : 'text-app-muted'"><AppIcon v-if="stage.isDone" name="check" class="!size-4 text-app-link" />{{ stage.label }}</p>
      <p class="mt-0.5 break-words text-sm text-app-muted">{{ stage.detail }}</p>
    </li>
  </ol>
</template>
