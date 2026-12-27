<script setup lang="ts">
import type { PaymentInput } from '~/utils/payments';

/** What is written down of every payment. */
const form = defineModel<PaymentInput>({ required: true });
defineProps<{ errors: Record<string, string>; placeholder?: string }>();
const today = useToday();
</script>

<template>
  <div class="grid gap-x-6 gap-y-5 sm:grid-cols-2">
    <AppInput v-model="form.description" label="What it is for" required autocomplete="off" :maxlength="255" :placeholder="placeholder" class="sm:col-span-full" :error="errors.description" />
    <AppInput v-model="form.amount" label="Amount (₱)" required type="number" min="0.01" step="0.01" inputmode="decimal" :error="errors.amount" />
    <AppCombobox v-model="form.method" label="Paid with" required :items="PAYMENT_METHODS" :error="errors.method" />
    <AppInput v-if="form.method !== 'cash'" v-model="form.reference" :label="form.method === 'check' ? 'Check number' : 'Reference number'" required autocomplete="off" :maxlength="100" class="sm:col-span-full" :error="errors.reference" />
    <AppInput v-model="form.receipt_number" label="Official receipt number" required autocomplete="off" :maxlength="50" :error="errors.receipt_number" />
    <AppInput v-model="form.paid_on" label="Date paid" required type="date" :max="today" :error="errors.paid_on" />
  </div>
</template>
