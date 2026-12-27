<script setup lang="ts">
import type { EnrollmentPayment, PricePlan } from '~/api/types';
import type { PaymentInput } from '~/utils/payments';

/** Records money that was received. It can't be changed afterwards, only voided. */
const props = defineProps<{ enrollment: EnrollmentPayment }>();
const emit = defineEmits<{ saved: [enrollment: EnrollmentPayment] }>();

/** Until it is chosen, how the tuition is paid can be chosen together with a payment. */
const plan = ref<PricePlan | ''>('');
const choices = computed(() => (props.enrollment.can_change_plan && !props.enrollment.price_plan ? planChoices(props.enrollment) : []));
/** Only the enrollment fee can be paid without it. */
const needsPlan = computed(() => feeLeft(props.enrollment) === 0);
const planItems = computed(() => (needsPlan.value ? choices.value : [{ value: '' as const, label: 'Decide later' }, ...choices.value]));

const owed = computed(() => withPlan(props.enrollment, choices.value.length ? plan.value : ''));
const next = computed(() => nextToPay(owed.value));
/** To fill in with one click: what comes next, and all that is left. */
const amounts = computed(() => {
  const { left } = owed.value;
  return left && left !== next.value?.amount ? [...(next.value ? [next.value] : []), { label: 'All that is left', amount: left }] : [];
});

const form = reactive<PaymentInput>({ description: '', amount: next.value?.amount ?? '', method: 'cash', reference: '', receipt_number: '', paid_on: useToday().value });
form.description = paymentFor(owed.value, Number(form.amount));
// What the page filled in follows the plan and the amount. What someone typed stays.
watch(() => next.value?.amount ?? '', (now, before) => {
  if (form.amount === before) form.amount = now;
});
watch(() => paymentFor(owed.value, Number(form.amount)), (now, before) => {
  if (form.description === before || !form.description.trim()) form.description = now;
});

const { saving, message, errors, submit } = useForm();
/** Without a field to show it at, a problem is on top. */
const isShownBelow = computed(() => Object.keys(errors.value).some((field) => (field === 'price_plan' ? choices.value.length : field in form)));
const box = ref<HTMLFormElement>();
const save = async () => {
  let saved: EnrollmentPayment | undefined;
  const isDone = await submit(async () => {
    saved = (await apiRequest<{ data: EnrollmentPayment }>(`/api/payments/${props.enrollment.uuid}`, 'POST', {
      ...paymentBody(form),
      ...(choices.value.length && plan.value ? { price_plan: plan.value } : {}),
    })).data;
  });
  if (isDone && saved) {
    const isReady = props.enrollment.status === 'approved' && saved.status === 'paid';
    const rest = saved.left === 0 ? 'Everything is paid.' : saved.left ? `${peso(saved.left)} left to pay.` : '';
    useToast().success(`Received ${peso(Number(form.amount))} from ${saved.name}.`, [isReady && 'The registrar can enroll them now.', rest].filter(Boolean).join(' ') || undefined);
    emit('saved', saved);
    return;
  }
  await nextTick();
  box.value?.querySelector<HTMLElement>('[aria-invalid=true]')?.focus();
};
</script>

<template>
  <form ref="box" novalidate @submit.prevent="save">
    <AppAlert :message="isShownBelow ? '' : message" class="mb-5" />
    <div :inert="saving" class="space-y-5">
      <AppCombobox v-if="choices.length" v-model="plan" label="How the tuition is paid" :required="needsPlan" :items="planItems" :error="errors.price_plan" />
      <div v-if="amounts.length" role="group" aria-label="Fill in an amount" class="flex flex-wrap gap-2.5">
        <button
          v-for="item in amounts"
          :key="item.label"
          type="button"
          class="app-button gap-2"
          :class="form.amount === item.amount ? '!border-primary-500 bg-primary-500/10' : ''"
          :aria-pressed="form.amount === item.amount"
          @click="form.amount = item.amount"
        >
          {{ item.label }}<span class="font-semibold tabular-nums">{{ peso(item.amount) }}</span>
        </button>
      </div>
      <PaymentFields v-model="form" :errors="errors" />
    </div>
    <button type="submit" class="pill-primary mt-6 !px-6 disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : 'Record payment' }}</button>
  </form>
</template>
