<script setup lang="ts">
import type { OtherPayment, SchoolBrief } from '~/api/types';
import type { PaymentInput } from '~/utils/payments';

/** A payment for something else than an enrollment, like a uniform or an ID. */
definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Receive other payment | ENJ Universal Skills Development Institute' });

const list = useState('payment-list', () => OTHER_PAYMENTS_PATH);
const back = computed(() => (list.value.includes('tab=others') ? list.value : OTHER_PAYMENTS_PATH));
const { hasMany } = useSchools();

const student = ref('');
const { items, find } = usePeopleSearch(
  async (search) => (await apiRequest<{ data: { uuid: string; name: string; student_number: string; school: SchoolBrief }[] }>('/api/payments/students', 'GET', search ? { search } : {})).data
    .map(({ uuid, name, student_number, school }) => ({ uuid, name, detail: [student_number, hasMany.value && school.name].filter(Boolean).join(', ') })),
  () => student.value,
);
const form = reactive<PaymentInput>({ description: '', amount: '', method: 'cash', reference: '', receipt_number: '', paid_on: useToday().value });

const { leavingTo, leave } = useLeaving(() => [student.value, form]);
const { saving, message, errors, submit } = useForm();
const isShownBelow = computed(() => Object.keys(errors.value).some((field) => field === 'student_uuid' || field in form));
const box = ref<HTMLFormElement>();
const save = async () => {
  let saved: OtherPayment | undefined;
  const isDone = await submit(async () => {
    saved = (await apiRequest<{ data: OtherPayment }>('/api/payments/others', 'POST', { student_uuid: student.value || null, ...paymentBody(form) })).data;
  });
  if (isDone && saved) {
    useToast().success(`Received ${peso(saved.amount)} from ${saved.student.name}.`);
    await leave(back.value);
    return;
  }
  await nextTick();
  box.value?.querySelector<HTMLElement>('[aria-invalid=true]')?.focus();
};
</script>

<template>
  <div>
    <NuxtLink :to="back" class="-ml-2 inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline"><AppIcon name="left" class="!size-3.5" />Other payments</NuxtLink>
    <h1 class="mt-1 text-2xl font-semibold">Receive other payment</h1>
    <form ref="box" novalidate class="app-card mt-5 max-w-3xl sm:px-7 sm:py-6" @submit.prevent="save">
      <AppAlert :message="isShownBelow ? '' : message" class="mb-5" />
      <!-- Nothing can be typed while it is saving, it would get lost. -->
      <div :inert="saving" class="space-y-5">
        <AppCombobox v-model="student" label="Student" required search remote :items="items" placeholder="Choose a student" empty="Nobody found. Try part of a name or student number." :error="errors.student_uuid" @find="find" />
        <PaymentFields v-model="form" :errors="errors" placeholder="School uniform" />
      </div>
      <div class="mt-7 flex flex-wrap gap-3">
        <NuxtLink :to="back" class="app-button !px-6">Cancel</NuxtLink>
        <button type="submit" class="pill-primary disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : 'Record payment' }}</button>
      </div>
    </form>

    <AppDialog v-if="leavingTo" title="Discard changes?" @close="leavingTo = ''">
      <p class="leading-relaxed text-app-muted">This payment isn't recorded yet.</p>
      <template #buttons>
        <button type="button" class="app-button !px-6" @click="leavingTo = ''">Keep editing</button>
        <button type="button" class="pill bg-danger text-white hover:brightness-90" @click="leave()">Discard</button>
      </template>
    </AppDialog>
  </div>
</template>
