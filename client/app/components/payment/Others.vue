<script setup lang="ts">
import type { OtherPayment } from '~/api/types';

/** Payments for something else than an enrollment, like a uniform or an ID. The newest first. */
const { hasMany, school, schoolItems } = useTermFilter();
const search = ref('');
const { data, error, isLoading, refresh, loadMore } = usePagedList<OtherPayment>('/api/payments/others', () => ({ school: school.value, search: search.value.trim() }));

const voiding = ref<OtherPayment>();
const send = async (reason: string) => (await apiRequest<{ data: OtherPayment }>(`/api/payments/others/${voiding.value!.uuid}/void`, 'POST', { reason })).data;
/** Its button is gone, so the keyboard goes to its row. */
const show = async (saved: OtherPayment) => {
  if (data.value) data.value = { ...data.value, data: data.value.data.map((item) => (item.uuid === saved.uuid ? saved : item)) };
  await nextTick();
  document.getElementById(`payment-${saved.uuid}`)?.focus();
};
</script>

<template>
  <div>
    <div class="mt-5 flex flex-wrap items-end gap-4">
      <AppSearch v-model="search" label="Find a payment" placeholder="Search by student, description or receipt" :maxlength="100" class="w-full sm:w-96" />
      <AppCombobox v-if="hasMany" v-model="school" label="School" :items="schoolItems" :search="schoolItems.length > 8" class="w-full sm:w-64" />
    </div>
    <div :aria-busy="isLoading">
      <AppLoad :data="data" :error="error" what="other payments" class="mt-5" @retry="refresh()">
        <template v-if="data">
          <ul v-if="data.data.length" class="mt-5 divide-y divide-app-line overflow-hidden rounded-xl bg-app-card text-sm transition-opacity" :class="isLoading ? 'opacity-60' : ''">
            <li v-for="item in data.data" :id="`payment-${item.uuid}`" :key="item.uuid" tabindex="-1" class="flex items-start gap-4 px-4 py-3.5 focus-visible:-outline-offset-4 sm:px-6">
              <div class="grid min-w-0 flex-1 gap-x-6 gap-y-1.5 lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
                <div class="min-w-0 break-words">
                  <p class="text-base font-semibold">{{ item.student.name }}</p>
                  <p class="text-app-muted">{{ [item.student.student_number, hasMany && !school && item.school.name].filter(Boolean).join(', ') }}</p>
                </div>
                <PaymentDetails :payment="item" />
              </div>
              <div class="shrink-0 text-right">
                <PaymentAmount :payment="item" />
                <button v-if="!item.voided_at" type="button" class="app-button mt-1.5" :aria-label="`Void the payment with receipt ${item.receipt_number}`" @click="voiding = item">Void</button>
              </div>
            </li>
          </ul>
          <p v-else class="app-card mt-5 text-app-muted" :class="isLoading ? 'opacity-60' : ''">{{ search.trim() ? 'Nothing found. Try part of a name, a description or a receipt number.' : 'No other payments yet. Use Receive other payment when a student pays for something like a uniform, an ID or a certificate.' }}</p>
          <div v-if="data.meta.current_page < data.meta.last_page" class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-app-muted">
            <button type="button" class="app-button text-app-ink" :disabled="isLoading" @click="loadMore">{{ isLoading ? 'Loading…' : 'Load more' }}</button>
            {{ data.data.length }} of {{ data.meta.total.toLocaleString('en-US') }}
          </div>
          <p v-if="error" role="alert" class="mt-3 text-sm text-app-danger">{{ errorText(error) }}</p>
        </template>
      </AppLoad>
    </div>
    <PaymentVoid v-if="voiding" :payment="voiding" :send="send" @close="voiding = undefined" @saved="show" />
  </div>
</template>
