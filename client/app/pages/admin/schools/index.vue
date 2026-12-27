<script setup lang="ts">
import type { School, SchoolDraft, SchoolStatus } from '~/api/types';

definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Schools | ENJ Universal Skills Development Institute' });

const { schools, data, error, load } = useSchools();
const { data: drafts, refresh: loadDrafts } = useApi<SchoolDraft[]>('/api/school-drafts');

const edit = (school: School, step?: number) => navigateTo(schoolPath(school.uuid, step));
const located = ref<School>();
// Schools are never deleted, so their people, classes and documents stay.
const stopping = ref<School>();
const setStatus = async (school: School, status: SchoolStatus) => {
  await apiRequest(`/api/schools/${school.uuid}`, 'PUT', { status });
  useToast().success(`${school.name} is ${status} now.`);
  await load(true);
};
const toggle = async (school: School) => {
  if (school.status !== 'inactive') {
    stopping.value = school;
    return;
  }
  try {
    await setStatus(school, 'active');
  } catch (problem) {
    useToast().error(`Couldn't make ${school.name} active.`, errorText(problem));
  }
};
const draftName = (draft: SchoolDraft) => String(draft.form.name ?? '').trim() || 'School without a name';
const removingDraft = ref<SchoolDraft>();
const removeDraft = async () => {
  await apiRequest(`/api/school-drafts/${removingDraft.value!.uuid}`, 'DELETE');
  useToast().success('Deleted the draft.');
  await loadDrafts();
};

const shown = ref<SchoolStatus | 'all'>('all');
const tabs = computed(() => [{ id: 'all' as const, label: 'All', count: schools.value.length }, ...SCHOOL_STATUSES.map(({ value, label }) => ({ id: value, label, count: schools.value.filter(({ status }) => status === value).length }))]);
// Active ones first, then opening soon, then inactive. Within those they stay in order of name.
const rank = ({ status }: School) => SCHOOL_STATUSES.findIndex(({ value }) => value === status);
const visible = computed(() => schools.value.filter(({ status }) => shown.value === 'all' || status === shown.value).sort((a, b) => rank(a) - rank(b)));
const kind = computed(() => SCHOOL_STATUSES.find(({ value }) => value === shown.value)?.label.toLowerCase());
</script>

<template>
  <div>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-4">
      <h1 class="text-2xl font-semibold">Schools</h1>
      <NuxtLink to="/admin/schools/new" class="pill-primary gap-2 !px-5"><AppIcon name="plus" class="!size-4" />Add school</NuxtLink>
    </div>
    <p class="mt-2 max-w-prose text-pretty text-app-muted">Students and classes belong to one school, staff to one or more. Courses, modules and announcements are for all of them.</p>

    <section v-if="drafts?.length" aria-labelledby="drafts" class="app-card mt-6">
      <h2 id="drafts" class="font-semibold">Drafts</h2>
      <ul class="mt-1 divide-y divide-app-line">
        <li v-for="draft in drafts" :key="draft.uuid" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
          <div class="min-w-0 flex-1 basis-56">
            <p class="break-words text-[0.9375rem] font-medium">{{ draftName(draft) }}</p>
            <p class="text-sm text-app-muted">Step {{ draft.step }} of {{ SCHOOL_STEPS.length }}, saved {{ longDate(draft.updated_at) }} at {{ schoolTime(draft.updated_at) }}</p>
          </div>
          <NuxtLink :to="`/admin/schools/new?draft=${shortId(draft.uuid)}`" class="app-button !px-5" :aria-label="`Continue ${draftName(draft)}`">Continue</NuxtLink>
          <button type="button" class="app-icon-button" title="Delete" :aria-label="`Delete draft ${draftName(draft)}`" @click="removingDraft = draft"><AppIcon name="trash" class="!size-4" /></button>
        </li>
      </ul>
    </section>

    <AppLoad :data="data" :error="error" what="schools" class="mt-6" @retry="load(true)">
      <template v-if="schools.length">
        <AppPillTabs v-model="shown" :tabs="tabs" label="Status" panel="schools" class="mt-6" />
        <div id="schools" role="tabpanel" :aria-labelledby="`tab-${shown}`" class="mt-5 grid gap-5 lg:grid-cols-2" :class="schools.length > 2 ? 'min-[1700px]:grid-cols-3' : ''">
          <SchoolCard v-for="school in visible" :key="school.uuid" :school="school" @edit="edit(school, $event)" @where="located = school" @toggle="toggle(school)" />
          <p v-if="!visible.length" class="app-card text-app-muted lg:col-span-full">No {{ kind }} schools.</p>
        </div>
      </template>
      <p v-else class="app-card mt-6 text-app-muted">No schools yet. Use Add school to make the first one.</p>
    </AppLoad>

    <SchoolWhere v-if="located" :school="located" @close="located = undefined" @pin="edit(located, 2)" />
    <AppConfirm v-if="stopping" title="Make school inactive?" button="Make inactive" safe :action="() => setStatus(stopping!, 'inactive')" @close="stopping = undefined">"{{ stopping.name }}" moves to the Inactive tab. Nothing in it is deleted, and you can make it active again at any time.</AppConfirm>
    <AppConfirm v-if="removingDraft" title="Delete draft?" button="Delete" :action="removeDraft" @close="removingDraft = undefined">"{{ draftName(removingDraft) }}" and its documents will be gone. You can't undo this.</AppConfirm>
  </div>
</template>
