<script setup lang="ts">
import type { EnrollmentPayment, Payment } from '~/api/types';

/** The payments of one enrollment: receive one, choose how the tuition is paid, or void one. */
definePageMeta({ layout: 'admin' });

const { data: enrollment, error, refresh } = useApi<EnrollmentPayment>(`/api/payments/${useRoute().params.uuid}`);
useSeoMeta({ title: () => `${enrollment.value?.name || 'Payments'} | ENJ Universal Skills Development Institute` });
const list = useState('payment-list', () => '/admin/payments');

const about = computed(() => {
  const { student_number, student_type, program: { name, level }, year_level, term, school } = enrollment.value!;
  return [student_number ?? studentTypeLabel(student_type), name, yearLevelText(level, year_level), term.name, school.name].filter(Boolean).join(', ');
});
const status = computed(() => paymentStatus(enrollment.value!.status));
const isOpen = computed(() => ['approved', 'paid', 'enrolled'].includes(enrollment.value!.status));
/** Why nothing can be received now. */
const closed = computed(() => {
  if (!isOpen.value) return 'The registrar is correcting this enrollment. It can be paid once it is approved again.';
  const { left, paid, covered_by, status: now } = enrollment.value!;
  const why = covered_by || !paid ? 'Nothing has to be paid here.' : left === 0 ? 'Everything is paid.' : 'The enrollment fee is paid.';
  return now === 'paid' ? `${why} The registrar can enroll them now.` : why;
});
const canChoose = computed(() => enrollment.value!.can_change_plan && planChoices(enrollment.value!).length > (enrollment.value!.price_plan ? 1 : 0));

const isChoosing = ref(false);
const voiding = ref<Payment>();
const sendVoid = async (reason: string) => (await apiRequest<{ data: EnrollmentPayment }>(`/api/payments/${enrollment.value!.uuid}/${voiding.value!.uuid}/void`, 'POST', { reason })).data;
const title = ref<HTMLElement>();
/** The form or button that was used can be gone, so the keyboard goes to the top. */
const show = async (saved: EnrollmentPayment) => {
  enrollment.value = saved;
  await nextTick();
  title.value?.focus();
};
</script>

<template>
  <div>
    <NuxtLink :to="list" class="-ml-2 inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline"><AppIcon name="left" class="!size-3.5" />Payments</NuxtLink>
    <AppLoad :data="enrollment" :error="error" what="these payments" class="mt-2" @retry="refresh()">
      <div v-if="enrollment" class="mt-1">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
          <h1 ref="title" tabindex="-1" class="min-w-0 text-balance break-words text-2xl font-semibold leading-tight outline-none sm:text-3xl">{{ enrollment.name }}</h1>
          <span class="rounded-full px-3 py-1 text-sm font-medium" :class="status.badge"><span class="sr-only">Status: </span>{{ status.label }}</span>
        </div>
        <p class="mt-2 break-words text-app-muted">{{ about }}</p>

        <div class="mt-6 grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
          <section aria-labelledby="receive-title" class="app-card sm:px-7 sm:py-6">
            <h2 id="receive-title" class="mb-4 font-semibold">{{ enrollment.can_pay ? 'Receive payment' : 'Payment' }}</h2>
            <PaymentReceive v-if="enrollment.can_pay" :key="`${enrollment.payments?.length} ${enrollment.paid}`" :enrollment="enrollment" @saved="show" />
            <p v-else class="flex items-start gap-3 text-pretty"><AppIcon :name="isOpen ? 'check' : 'clock'" class="mt-0.5 text-app-link" />{{ closed }}</p>
          </section>
          <section aria-labelledby="payments-title" class="app-card sm:px-7 sm:py-6">
            <h2 id="payments-title" class="font-semibold">Tuition</h2>
            <PaymentSums :of="enrollment" class="mt-3">
              <button v-if="canChoose" type="button" class="app-button mt-3" @click="isChoosing = true">{{ enrollment.price_plan ? 'Change how the tuition is paid' : 'Choose how the tuition is paid' }}</button>
            </PaymentSums>
            <PaymentList v-if="enrollment.payments?.length" :payments="enrollment.payments" :can-void="enrollment.can_void" class="mt-4 border-t border-app-line" @void="voiding = $event" />
            <p v-else-if="!enrollment.covered_by" class="mt-4 border-t border-app-line pt-4 text-sm text-app-muted">No payments yet.</p>
          </section>
        </div>
      </div>
    </AppLoad>
    <PaymentPlan v-if="isChoosing && enrollment" :enrollment="enrollment" @close="isChoosing = false" @saved="show" />
    <PaymentVoid v-if="voiding && enrollment" :payment="voiding" :send="sendVoid" @close="voiding = undefined" @saved="show" />
  </div>
</template>
