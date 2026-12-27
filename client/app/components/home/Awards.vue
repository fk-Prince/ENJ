<script setup lang="ts">
import type { Award } from '~/api/types';

const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
const { data, error, refresh } = useApi<Award[]>('/api/awards');

const editing = ref<Award | null>();
const removing = ref<Award>();
const saved = () => {
  useToast().success(editing.value ? 'Saved the award.' : 'Gave the award.');
  editing.value = undefined;
  void refresh();
};
const remove = async () => {
  await apiRequest(`/api/awards/${removing.value!.uuid}`, 'DELETE');
  await refresh();
};
</script>

<template>
  <HomeWidget title="Awards" icon="award" :count="data?.length">
    <template #action>
      <button v-if="isAdmin" type="button" class="app-icon-button" aria-label="Give an award" @click="editing = null"><AppIcon name="plus" /></button>
    </template>
    <AppLoad :data="data" :error="error" what="awards" @retry="refresh()">
      <p v-if="!data?.length" class="py-2 text-sm text-app-muted">{{ isAdmin ? 'No awards given yet.' : 'No awards yet. The ones you receive show up here.' }}</p>
      <ul v-else class="divide-y divide-app-line text-sm">
        <li v-for="item in data" :key="item.uuid" class="flex items-center gap-3 py-2.5">
          <span class="grid size-10 shrink-0 place-items-center rounded-full bg-accent-500 text-secondary-900"><AppIcon name="award" /></span>
          <span class="min-w-0 flex-1">
            <span class="block break-words font-medium">{{ item.title }}</span>
            <span v-if="isAdmin" class="block text-app-muted">{{ item.student.name }}</span>
            <span v-if="item.description || item.course" class="block text-app-muted">{{ item.description || item.course?.title }}</span>
          </span>
          <span v-if="isAdmin" class="-mr-2 flex">
            <button type="button" class="app-icon-button" :aria-label="`Edit ${item.title} of ${item.student.name}`" @click="editing = item"><AppIcon name="edit" class="!size-4" /></button>
            <button type="button" class="app-icon-button" :aria-label="`Remove ${item.title} of ${item.student.name}`" @click="removing = item"><AppIcon name="trash" class="!size-4" /></button>
          </span>
        </li>
      </ul>
    </AppLoad>
    <HomeAwardForm v-if="editing !== undefined" :award="editing" @close="editing = undefined" @saved="saved" />
    <AppConfirm v-if="removing" title="Remove award?" button="Remove" :action="remove" @close="removing = undefined">{{ removing.student.name }} will no longer have "{{ removing.title }}". You can't undo this.</AppConfirm>
  </HomeWidget>
</template>
