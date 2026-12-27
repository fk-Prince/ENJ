<script setup lang="ts">
import type { TermEnrollment } from '~/api/types';

/** What was paid, for the registrar to check before enrolling. Only the cashier changes it. */
const props = defineProps<{ enrollment: TermEnrollment; /** Without what was voided. */ onlyValid?: boolean }>();
const user = useUser();
const payments = computed(() => (props.onlyValid ? validPayments(props.enrollment.payments) : props.enrollment.payments ?? []));
const note = computed(() => {
  const { status, left, paid, covered_by } = props.enrollment;
  if (covered_by) return '';
  if (status === 'approved') return paid ? 'The enrollment fee is not complete yet.' : 'Waiting for the cashier to receive the enrollment fee.';
  if (status === 'paid' && left) return 'They can be enrolled now. The rest can be paid later.';
  return paid ? '' : 'Nothing is paid for this enrollment.';
});
/** The tuition can still be paid after they are enrolled. */
const canReceive = computed(() => isAdminRole(user.value?.role) && (props.enrollment.status === 'approved' || (['paid', 'enrolled'].includes(props.enrollment.status) && !!props.enrollment.left)));
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
      <h2 class="font-semibold">Payment</h2>
      <NuxtLink v-if="canReceive" :to="paymentPath(enrollment.uuid)" class="app-button">Receive payment</NuxtLink>
    </div>
    <PaymentSums :of="enrollment" class="mt-3 max-w-md" />
    <p v-if="note" class="mt-4 text-sm text-app-muted">{{ note }}</p>
    <PaymentList v-if="payments.length" :payments="payments" class="mt-4 border-t border-app-line" />
  </div>
</template>
