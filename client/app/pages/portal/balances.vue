<script setup lang="ts">
import type { OwnEnrollment } from '~/api/types';

/** What the student has to pay and what they paid. They pay at the cashier. */
definePageMeta({ layout: 'portal' });
useSeoMeta({ title: 'Balances | ENJ Universal Skills Development Institute' });

const balance = (enrollment: OwnEnrollment) => {
  const left = amountLeft(enrollment);
  return left === null ? 'No fixed amount' : peso(left);
};
/** Without a plan, the tuition isn't known yet. */
const total = (enrollment: OwnEnrollment) => assessmentOf(enrollment).reduce((sum, { price }) => sum + price, 0);
</script>

<template>
  <PortalPage title="Balances" can-print>
    <template #end="{ enrollment }">
      <p class="text-sm">{{ enrollment.price_plan || enrollment.covered_by ? 'Total balance' : 'Balance so far' }} <span class="block text-xl font-semibold tabular-nums text-app-link">{{ balance(enrollment) }}</span></p>
    </template>
    <template #default="{ enrollment }">
      <div class="grid items-start gap-4 xl:grid-cols-2">
        <PortalCard :title="`Charges for ${enrollment.term.name}`">
          <p v-if="enrollment.covered_by" class="px-5 py-4 text-sm leading-relaxed">Your enrollment for {{ enrollment.covered_by.term }} covers this term too, so nothing has to be paid here.</p>
          <div v-else class="p-3 text-sm">
            <ul class="space-y-1.5">
              <li v-for="part in assessmentOf(enrollment)" :key="part.label" class="flex items-center justify-between gap-4 rounded bg-app-raised px-4 py-3">
                <span class="min-w-0"><span class="block font-medium">{{ part.label }}</span><span class="text-xs text-app-muted">{{ part.left ? (part.paid ? `${peso(part.left)} left` : 'Not paid yet') : 'Paid' }}</span></span>
                <span class="shrink-0 font-medium tabular-nums">{{ peso(part.price) }}</span>
              </li>
            </ul>
            <p v-if="total(enrollment)" class="mt-1.5 flex justify-between gap-4 rounded bg-accent-400 px-4 py-3 font-semibold text-secondary-900"><span>{{ enrollment.price_plan ? 'Total' : 'Total so far' }}</span><span class="tabular-nums">{{ peso(total(enrollment)) }}</span></p>
            <p v-if="!enrollment.price_plan" class="px-1 pt-3 text-app-muted">{{ enrollment.enrollment_fee === null ? 'The enrollment fee has no fixed amount.' : '' }} The cashier adds the tuition once you choose how to pay it.</p>
          </div>
        </PortalCard>
        <PortalCard :title="`Payments for ${enrollment.term.name}`">
          <ul v-if="enrollment.payments?.length" class="space-y-3 p-3 text-sm">
            <li v-for="item in enrollment.payments" :key="item.uuid">
              <p class="flex flex-wrap justify-between gap-x-4 rounded bg-app-raised px-4 py-2.5 font-medium"><span>{{ fullDate(item.paid_on) }}</span><span class="break-all">Receipt {{ item.receipt_number }}</span></p>
              <p class="flex items-baseline justify-between gap-4 px-4 pt-2.5">
                <span class="min-w-0 break-words">{{ item.description }}<span class="block text-app-muted">{{ paymentMethodLabel(item.method) }}<template v-if="item.reference">, reference {{ item.reference }}</template></span></span>
                <span class="shrink-0 font-semibold tabular-nums text-app-link">{{ peso(item.amount) }}</span>
              </p>
            </li>
          </ul>
          <p v-if="enrollment.payments?.length" class="flex justify-between gap-4 border-t border-app-line px-7 py-3 text-sm font-semibold"><span>Total paid</span><span class="tabular-nums">{{ peso(enrollment.paid ?? 0) }}</span></p>
          <p v-else class="px-5 py-4 text-sm text-app-muted">No payments yet. You pay at the cashier of your school.</p>
        </PortalCard>
      </div>
    </template>
  </PortalPage>
</template>
