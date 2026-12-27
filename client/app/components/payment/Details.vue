<script setup lang="ts">
import type { Payment } from '~/api/types';

/** What a payment was for, how and when it was paid, and who received it. */
defineProps<{ payment: Payment }>();
</script>

<template>
  <div class="min-w-0 break-words">
    <p class="font-medium">{{ payment.description }}</p>
    <p>Receipt {{ payment.receipt_number }}</p>
    <p class="text-app-muted">{{ paymentMethodLabel(payment.method) }}<template v-if="payment.reference">, reference {{ payment.reference }}</template></p>
    <p class="text-app-muted">{{ formatDate(payment.paid_on, { month: 'short', day: 'numeric', year: 'numeric' }) }}<template v-if="payment.received_by">, received by {{ payment.received_by }}</template></p>
    <p v-if="payment.voided_at" class="mt-1">Voided {{ longDate(payment.voided_at) }}<template v-if="payment.voided_by"> by {{ payment.voided_by }}</template>: {{ payment.void_reason }}</p>
  </div>
</template>
