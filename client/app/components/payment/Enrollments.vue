<script setup lang="ts">
import type { EnrollmentPayment } from '~/api/types';

/** Who can pay their enrollment, who has something left to pay, and who is done. */
const route = useRoute();
const { terms, termData, termError, loadTerms, hasMany, term, school, isAllTerms, setQuery, termItems, schoolItems, filters } = useTermFilter();

const TABS = ['approved', 'balance', 'paid', 'enrolled', 'all'] as const;
type Tab = (typeof TABS)[number];
const tab = computed<Tab>({
  get: () => TABS.find((id) => id === route.query.status) ?? 'approved',
  set: (status) => { void setQuery({ status: status === 'approved' ? undefined : status }); },
});
const labelOf = (id: Tab) => (id === 'all' ? 'All' : id === 'balance' ? 'With balance' : paymentStatus(id).label);
const search = ref('');
const { data, error, isLoading, refresh, loadMore } = usePagedList<EnrollmentPayment>('/api/payments', () => (filters.value
  ? { ...filters.value, status: tab.value === 'all' ? '' : tab.value, search: search.value.trim() }
  : null));
const counts = computed(() => (data.value?.meta as { counts?: Record<Tab, number> } | undefined)?.counts);
const tabs = computed(() => TABS.map((id) => ({ id, label: labelOf(id), count: counts.value?.[id] })));
const emptyText = computed(() => {
  const where = isAllTerms.value ? '' : ' in this term';
  if (search.value.trim()) return 'Nobody found. Try part of a name or student number, or look under All.';
  return {
    approved: `Nobody has to pay an enrollment fee${where} right now. Students come here once the registrar approves their enrollment.`,
    balance: `Nobody has tuition left to pay${where}.`,
    paid: `Nobody is ready to enroll${where} right now. Students come here once their enrollment fee is paid.`,
    enrolled: `Nobody is enrolled${where} yet.`,
    all: `No payments${where} yet.`,
  }[tab.value];
});
</script>

<template>
  <AppLoad :data="termData" :error="termError" what="payments" class="mt-5" @retry="loadTerms(true)">
    <p v-if="!terms.length" class="app-card mt-5 text-app-muted">There is no term yet. Payments come here once students are enrolled for a term.</p>
    <div v-else>
      <div class="mt-5 flex flex-wrap items-end gap-4">
        <AppSearch v-model="search" label="Find a student" placeholder="Search by name or student number" :maxlength="100" class="w-full sm:w-80" />
        <AppCombobox v-model="term" label="Term" :items="termItems" :search="termItems.length > 8" class="w-full sm:w-64" />
        <AppCombobox v-if="hasMany" v-model="school" label="School" :items="schoolItems" :search="schoolItems.length > 8" class="w-full sm:w-64" />
      </div>
      <AppPillTabs v-model="tab" :tabs="tabs" label="Status" panel="payments" class="mt-5" />
      <div id="payments" role="tabpanel" :aria-labelledby="`tab-${tab}`" :aria-busy="isLoading">
        <AppLoad :data="data" :error="error" what="payments" class="mt-5" @retry="refresh()">
          <template v-if="data">
            <PaymentRecords v-if="data.data.length" :enrollments="data.data" :show-term="isAllTerms" :show-school="hasMany && !school" class="mt-5 transition-opacity" :class="isLoading ? 'opacity-60' : ''" />
            <p v-else class="app-card mt-5 text-app-muted" :class="isLoading ? 'opacity-60' : ''">{{ emptyText }}</p>
            <div v-if="data.meta.current_page < data.meta.last_page" class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-app-muted">
              <button type="button" class="app-button text-app-ink" :disabled="isLoading" @click="loadMore">{{ isLoading ? 'Loading…' : 'Load more' }}</button>
              {{ data.data.length }} of {{ data.meta.total.toLocaleString('en-US') }}
            </div>
            <p v-if="error" role="alert" class="mt-3 text-sm text-app-danger">{{ errorText(error) }}</p>
          </template>
        </AppLoad>
      </div>
    </div>
  </AppLoad>
</template>
