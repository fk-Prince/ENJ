<script setup lang="ts">
import type { Announcement } from '~/api/types';

definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Announcements | ENJ Universal Skills Development Institute' });

const { data, error, refresh } = useApi<Announcement[]>('/api/announcements');

/** Not set: closed. Null: a new one. */
const editing = ref<Announcement | null>();
const removing = ref<Announcement>();
const saved = () => {
  useToast().success(editing.value ? 'Saved the announcement.' : 'Posted the announcement.');
  editing.value = undefined;
  void refresh();
};
const remove = async () => {
  await apiRequest(`/api/announcements/${removing.value!.uuid}`, 'DELETE');
  useToast().success('Deleted the announcement.');
  await refresh();
};
</script>

<template>
  <div>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-4">
      <h1 class="text-2xl font-semibold">Announcements</h1>
      <button type="button" class="pill-primary gap-2 !px-5" @click="editing = null"><AppIcon name="plus" class="!size-4" />Add announcement</button>
    </div>
    <p class="mt-2 max-w-prose text-pretty text-app-muted">Everyone with an account can read these on their Home page.</p>

    <AppLoad :data="data" :error="error" what="announcements" class="mt-6" @retry="refresh()">
      <ul v-if="data?.length" class="mt-6 divide-y divide-app-line rounded-xl bg-app-card px-4 sm:px-6">
        <li v-for="item in data" :key="item.uuid" class="flex items-start justify-between gap-x-6 gap-y-3 py-5 max-md:flex-col">
          <div class="min-w-0">
            <h2 class="break-words font-medium">{{ item.title }}</h2>
            <p class="mt-0.5 text-sm text-app-muted">{{ formatDate(schoolDate(item.published_at), { month: 'short', day: 'numeric', year: 'numeric' }) }}</p>
            <p class="mt-2 max-w-prose whitespace-pre-line break-words text-[0.9375rem] leading-relaxed">{{ item.body }}</p>
          </div>
          <AdminRowActions :name="item.title" @edit="editing = item" @remove="removing = item" />
        </li>
      </ul>
      <p v-else class="app-card mt-6 text-app-muted">Nothing posted yet. Use Add announcement to tell everyone something.</p>
    </AppLoad>

    <HomeAnnouncementForm v-if="editing !== undefined" :announcement="editing" @close="editing = undefined" @saved="saved" />
    <AppConfirm v-if="removing" title="Delete announcement?" button="Delete" :action="remove" @close="removing = undefined">"{{ removing.title }}" will be gone for everyone. You can't undo this.</AppConfirm>
  </div>
</template>
