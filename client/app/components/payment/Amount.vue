<script setup lang="ts">
import type { Payment } from '~/api/types';

defineProps<{ payment: Payment }>();
</script>

<template>
  <p class="font-semibold tabular-nums"><span :class="payment.voided_at ? 'text-app-muted line-through' : ''">{{ peso(payment.amount) }}</span><span v-if="payment.voided_at" class="block text-app-danger">Voided</span></p>
</template>
