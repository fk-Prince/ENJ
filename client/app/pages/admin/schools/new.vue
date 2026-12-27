<script setup lang="ts">
import type { SchoolDraft } from '~/api/types';

definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Add school | ENJ Universal Skills Development Institute' });

// Only looked at once: saving the first draft puts it in the address too.
const draftId = String(useRoute().query.draft ?? '');
const { data, error, refresh } = useApi<SchoolDraft[]>('/api/school-drafts', !!draftId);
const { isFresh, reload } = useFresh(async () => { if (draftId) await refresh(); }, error);
const draft = computed(() => data.value?.find(({ uuid }) => isSameId(uuid, draftId)));
</script>

<template>
  <SchoolWizard v-if="!draftId || (draft && isFresh)" :draft="draftId ? draft : undefined" />
  <div v-else>
    <h1 class="flex min-h-11 items-center text-2xl font-semibold">Add school</h1>
    <AppLoad :data="isFresh && data" :error="error" what="this draft" class="mt-4" @retry="reload()">
      <p class="mt-4 text-app-muted">This draft isn't here anymore. It was deleted, or already made into a school. <NuxtLink to="/admin/schools" class="font-medium text-app-link underline underline-offset-4">Go to Schools</NuxtLink></p>
    </AppLoad>
  </div>
</template>
