<script setup lang="ts">
import type { EnrollmentStatus, TermEnrollment } from '~/api/types';

/** Every enrollment of a term, by how far it is. */
definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Enrollment | ENJ Universal Skills Development Institute' });

const route = useRoute();
const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
const { terms, termData, termError, loadTerms, hasMany, term, school, isAllTerms, setQuery, termItems, schoolItems, filters } = useTermFilter();

// The tab and filters are in the address, so they are still there after looking at one enrollment.
const listPath = useState('enrollment-list', () => '/admin/enrollment');
watch(() => route.fullPath, (path) => { listPath.value = path; }, { immediate: true });

const STATUSES: EnrollmentStatus[] = ['draft', 'pending', 'returned', 'approved', 'paid', 'enrolled'];
type Tab = EnrollmentStatus | 'all';
const tab = computed<Tab>({
  get: () => STATUSES.find((status) => status === route.query.status) ?? 'all',
  set: (status) => { void setQuery({ status: status === 'all' ? undefined : status }); },
});
const search = ref('');

const { data, error, isLoading, refresh, loadMore } = usePagedList<TermEnrollment>('/api/term-enrollments', () => (filters.value
  ? { ...filters.value, status: tab.value === 'all' ? '' : tab.value, search: search.value.trim() }
  : null));
const counts = computed(() => (data.value?.meta as { counts?: Record<EnrollmentStatus, number> } | undefined)?.counts);
const tabs = computed(() => [
  { id: 'all' as Tab, label: 'All', count: counts.value && STATUSES.reduce((sum, status) => sum + (counts.value?.[status] ?? 0), 0) },
  ...STATUSES.map((status) => ({ id: status as Tab, label: enrollmentStatus(status).label, count: counts.value && (counts.value[status] ?? 0) })),
]);
const emptyText = computed(() => {
  const where = tab.value === 'all' ? '' : ` in ${enrollmentStatus(tab.value).label}`;
  if (search.value.trim()) return `Nothing found${where}. Try part of a name or student number, or another term.`;
  if (tab.value !== 'all') return `No enrollments in ${enrollmentStatus(tab.value).label}${isAllTerms.value ? '' : ' this term'}.`;
  return `No enrollments${isAllTerms.value ? '' : ' in this term'} yet. Use Enroll a student to start one.`;
});

const removing = ref<TermEnrollment>();
const remove = async () => {
  await apiRequest(`/api/term-enrollments/${removing.value!.uuid}`, 'DELETE');
  useToast().success('Deleted the enrollment.');
  await refresh();
};
</script>

<template>
  <div>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-4 gap-y-3">
      <h1 class="text-2xl font-semibold">Enrollment</h1>
      <div class="flex flex-wrap gap-3">
        <NuxtLink to="/admin/enrollment/classes" class="app-button !px-5">Put students in classes</NuxtLink>
        <NuxtLink v-if="terms.length" to="/admin/enrollment/new" class="pill-primary gap-2 !px-5"><AppIcon name="plus" class="!size-4" />Enroll a student</NuxtLink>
      </div>
    </div>

    <AppLoad :data="termData" :error="termError" what="enrollments" class="mt-6" @retry="loadTerms(true)">
      <p v-if="!terms.length" class="app-card mt-6 text-app-muted">
        There is no term yet. Students enroll for a term, like a school year or a semester.
        <NuxtLink v-if="isAdmin" to="/admin/terms" class="font-medium text-app-link underline underline-offset-4">Add a term</NuxtLink><template v-else>An admin adds it.</template>
      </p>
      <template v-else>
        <div class="mt-5 flex flex-wrap items-end gap-4">
          <AppSearch v-model="search" label="Find an enrollment" placeholder="Search by name or student number" :maxlength="100" class="w-full sm:w-80" />
          <AppCombobox v-model="term" label="Term" :items="termItems" :search="termItems.length > 8" class="w-full sm:w-64" />
          <AppCombobox v-if="hasMany" v-model="school" label="School" :items="schoolItems" :search="schoolItems.length > 8" class="w-full sm:w-64" />
        </div>
        <AppPillTabs v-model="tab" :tabs="tabs" label="Status" panel="enrollments" class="mt-5" />

        <div id="enrollments" role="tabpanel" :aria-labelledby="`tab-${tab}`" :aria-busy="isLoading">
          <AppLoad :data="data" :error="error" what="enrollments" class="mt-5" @retry="refresh()">
            <template v-if="data">
              <EnrollmentRecords v-if="data.data.length" :enrollments="data.data" :show-term="isAllTerms" :show-school="hasMany && !school" class="mt-5 transition-opacity" :class="isLoading ? 'opacity-60' : ''" @remove="removing = $event" />
              <p v-else class="app-card mt-5 text-app-muted" :class="isLoading ? 'opacity-60' : ''">{{ emptyText }}</p>
              <div v-if="data.meta.current_page < data.meta.last_page" class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-app-muted">
                <button type="button" class="app-button text-app-ink" :disabled="isLoading" @click="loadMore">{{ isLoading ? 'Loading…' : 'Load more' }}</button>
                {{ data.data.length }} of {{ data.meta.total.toLocaleString('en-US') }}
              </div>
              <p v-if="error" role="alert" class="mt-3 text-sm text-app-danger">{{ errorText(error) }}</p>
            </template>
          </AppLoad>
        </div>
      </template>
    </AppLoad>

    <AppConfirm v-if="removing" title="Delete enrollment?" button="Delete" :action="remove" @close="removing = undefined">What was filled in for {{ removing.name || 'this student' }} in {{ removing.term.name }} and the documents will be gone. You can't undo this.</AppConfirm>
  </div>
</template>
