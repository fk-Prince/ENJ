<script setup lang="ts">
import type { EnrollmentPayment, TermEnrollment } from '~/api/types';
import type { Owed } from '~/utils/payments';

/** The tuition with its parts, what is paid and what is left. Until a plan is chosen, only the enrollment fee. */
const props = defineProps<{ of: Owed & Pick<TermEnrollment, 'covered_by'> & Partial<Pick<EnrollmentPayment, 'prices'>> }>();
const user = useUser();
const canOpen = computed(() => user.value?.role === 'school_cashier' || isAdminRole(user.value?.role));

const fee = computed(() => {
  const amount = props.of.enrollment_fee;
  if (typeof amount !== 'number') return 'No fixed amount';
  return amount ? peso(amount) : 'Not needed';
});
const hasPrices = computed(() => Object.values(props.of.prices ?? {}).some((price) => price !== null));
/** What the tuition is made of. Without fees there is nothing to split, only the exams. */
const parts = computed(() => {
  const { fee: enrollment, miscellaneous, rest } = tuitionParts(props.of);
  const { price_plan, exams } = props.of;
  const isExams = price_plan === 'exam' && !!exams;
  return [
    { label: 'Enrollment fee', amount: enrollment },
    { label: 'Miscellaneous', amount: miscellaneous },
    { label: isExams ? `Exams, ${exams} x ${peso(rest / exams)}` : 'Other tuition', amount: isExams || enrollment || miscellaneous ? rest : 0 },
  ].filter(({ amount }) => amount);
});
const left = computed(() => {
  if (props.of.price_plan) return { label: 'Left to pay', amount: props.of.left ?? 0 };
  return props.of.enrollment_fee ? { label: 'Left of the enrollment fee', amount: feeLeft(props.of) ?? 0 } : undefined;
});
</script>

<template>
  <p v-if="of.covered_by" class="text-pretty text-sm leading-relaxed">
    The enrollment for {{ of.covered_by.term }} covers this term too, so nothing has to be paid here. If something is still open, it is paid there.
    <NuxtLink v-if="canOpen" :to="paymentPath(of.covered_by.uuid)" class="font-medium text-app-link underline underline-offset-4">Open those payments</NuxtLink>
  </p>
  <div v-else>
    <dl class="text-sm tabular-nums [&>div]:flex [&>div]:items-baseline [&>div]:justify-between [&>div]:gap-4 [&>div]:py-1.5 [&_dd]:text-right">
      <template v-if="of.price_plan">
        <div class="font-medium"><dt>Tuition, {{ pricePlanLabel(of.price_plan).toLowerCase() }}</dt><dd>{{ peso(of.price ?? 0) }}</dd></div>
        <div v-for="part in parts" :key="part.label" class="!py-1 pl-4 text-app-muted"><dt>{{ part.label }}</dt><dd>{{ peso(part.amount) }}</dd></div>
      </template>
      <template v-else>
        <div><dt>Enrollment fee</dt><dd>{{ fee }}</dd></div>
        <div v-if="hasPrices"><dt>Tuition</dt><dd class="text-app-muted">Not chosen yet</dd></div>
      </template>
      <div :class="of.price_plan ? 'mt-1.5 border-t border-app-line !pt-3' : ''"><dt>Paid</dt><dd>{{ peso(of.paid ?? 0) }}</dd></div>
      <div v-if="left" class="text-base font-semibold"><dt>{{ left.label }}</dt><dd>{{ peso(left.amount) }}</dd></div>
    </dl>
    <slot />
    <PaymentExams v-if="of.price_plan === 'exam'" :of="of" class="mt-3 border-t border-app-line" />
  </div>
</template>
