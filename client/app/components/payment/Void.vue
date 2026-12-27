<script setup lang="ts" generic="T">
import type { Payment } from '~/api/types';

/** For a mistake, or money that was given back. */
const props = defineProps<{ payment: Payment; /** Asks the API, and answers with how it is now. */ send: (reason: string) => Promise<T> }>();
const emit = defineEmits<{ close: []; saved: [answer: T] }>();

const reason = ref('');
const formId = useId();
const { saving, message, errors, submit } = useForm();
const save = async () => {
  let answer: { now: T } | undefined;
  const isDone = await submit(async () => {
    answer = { now: await props.send(reason.value.trim()) };
  });
  if (!isDone || !answer) return;
  useToast().success(`Voided the payment with receipt ${props.payment.receipt_number}.`);
  // Closes first: while a popup is open, nothing behind it can get the focus.
  emit('close');
  emit('saved', answer.now);
};
</script>

<template>
  <AppDialog title="Void payment" :can-close="() => !saving" @close="$emit('close')">
    <form :id="formId" novalidate @submit.prevent="save">
      <AppAlert :message="errors.reason ? '' : message" class="mb-4" />
      <p class="mb-5 text-pretty break-words leading-relaxed text-app-muted">{{ peso(payment.amount) }} for "{{ payment.description }}" with receipt {{ payment.receipt_number }} won't count anymore. It stays in the list with your reason. You can't undo this.</p>
      <AppInput v-model="reason" label="Reason" required autofocus :rows="3" :maxlength="500" :disabled="saving" :error="errors.reason" />
    </form>
    <template #buttons>
      <button type="button" class="app-button !px-6" :disabled="saving" @click="$emit('close')">Cancel</button>
      <button type="submit" :form="formId" class="pill bg-danger text-white hover:brightness-90 disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : 'Void payment' }}</button>
    </template>
  </AppDialog>
</template>
