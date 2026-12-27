<script setup lang="ts">
import type { Announcement } from '~/api/types';

const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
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
  await refresh();
};
</script>

<template>
  <HomeWidget title="Announcements" icon="megaphone" :count="data?.length">
    <template #action>
      <button v-if="isAdmin" type="button" class="app-icon-button" aria-label="Add announcement" @click="editing = null"><AppIcon name="plus" /></button>
    </template>
    <AppLoad :data="data" :error="error" what="announcements" @retry="refresh()">
      <p v-if="!data?.length" class="py-2 text-sm text-app-muted">{{ isAdmin ? 'Nothing posted yet. Use the plus to tell everyone something.' : 'Nothing posted yet.' }}</p>
      <div v-else class="divide-y divide-app-line">
        <details v-for="item in data" :key="item.uuid" class="group text-sm">
          <summary class="flex min-h-12 cursor-pointer list-none items-center gap-3 py-2.5 [&::-webkit-details-marker]:hidden">
            <span class="min-w-0 flex-1"><span class="block font-medium">{{ item.title }}</span><span class="block text-app-muted">{{ formatDate(schoolDate(item.published_at), { month: 'short', day: 'numeric' }) }}</span></span>
            <AppIcon name="down" class="!size-4 transition-transform duration-200 group-open:rotate-180" />
          </summary>
          <p class="whitespace-pre-line break-words pb-3 leading-relaxed text-app-muted">{{ item.body }}</p>
          <div v-if="isAdmin" class="flex gap-2 pb-4">
            <button type="button" class="app-button" :aria-label="`Edit ${item.title}`" @click="editing = item">Edit</button>
            <button type="button" class="app-button" :aria-label="`Remove ${item.title}`" @click="removing = item">Remove</button>
          </div>
        </details>
      </div>
    </AppLoad>
    <HomeAnnouncementForm v-if="editing !== undefined" :announcement="editing" @close="editing = undefined" @saved="saved" />
    <AppConfirm v-if="removing" title="Remove announcement?" button="Remove" :action="remove" @close="removing = undefined">"{{ removing.title }}" will be gone for everyone. You can't undo this.</AppConfirm>
  </HomeWidget>
</template>
