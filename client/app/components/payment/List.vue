<script setup lang="ts">
import type { Payment } from '~/api/types';

/** The payments of an enrollment. A voided one stays, with the reason. */
defineProps<{ payments: Payment[]; canVoid?: boolean }>();
defineEmits<{ void: [payment: Payment] }>();
</script>

<template>
  <ul class="divide-y divide-app-line text-sm">
    <li v-for="item in payments" :key="item.uuid" class="flex items-start gap-4 py-3">
      <PaymentDetails :payment="item" class="flex-1" />
      <div class="shrink-0 text-right">
        <PaymentAmount :payment="item" />
        <button v-if="canVoid && !item.voided_at" type="button" class="app-button mt-1.5" :aria-label="`Void the payment with receipt ${item.receipt_number}`" @click="$emit('void', item)">Void</button>
      </div>
    </li>
  </ul>
</template>
