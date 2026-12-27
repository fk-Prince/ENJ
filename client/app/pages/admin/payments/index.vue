<script setup lang="ts">
/** For the cashier: the payments of enrollments, and for other things. */
definePageMeta({ layout: 'admin' });

const route = useRoute();
const TABS = [{ id: 'enrollment', label: 'Enrollment' }, { id: 'others', label: 'Other payments' }];
const tab = useTab(TABS);
useSeoMeta({ title: () => `${tab.value.id === 'others' ? 'Other payments' : 'Payments'} | ENJ Universal Skills Development Institute` });

const listPath = useState('payment-list', () => '/admin/payments');
watch(() => route.fullPath, (path) => { listPath.value = path; }, { immediate: true });
/** The term and the school stay when someone looks at the other list. */
const kept = computed(() => ({ term: route.query.term, school: route.query.school }));
</script>

<template>
  <div>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-4 gap-y-3">
      <h1 class="text-2xl font-semibold">Payments</h1>
      <NuxtLink v-if="tab.id === 'others'" to="/admin/payments/others/new" class="pill-primary gap-2 !px-5"><AppIcon name="plus" class="!size-4" />Receive other payment</NuxtLink>
    </div>
    <AppPageTabs :tabs="TABS" :current="tab.id" label="Payments" :query="kept" class="mt-3" />
    <PaymentOthers v-if="tab.id === 'others'" />
    <PaymentEnrollments v-else />
  </div>
</template>
