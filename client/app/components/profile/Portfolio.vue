<script setup lang="ts">
import type { PortfolioItem, StoredFile } from '~/api/types';

const props = defineProps<{ uuid: string; isMe: boolean; canRemove: boolean }>();
const { data: items, error, refresh } = useApi<PortfolioItem[]>(`/api/profiles/${props.uuid}/portfolio`);

const adding = ref(false);
const editing = ref<PortfolioItem>();
const removing = ref<PortfolioItem>();
const saved = async () => {
  useToast().success(adding.value ? 'Added to your portfolio.' : 'Saved the note.');
  adding.value = false;
  editing.value = undefined;
  await refresh();
};
const remove = async () => {
  await apiRequest(`/api/portfolio/${removing.value!.uuid}`, 'DELETE');
  await refresh();
};

const problem = ref('');
const download = async (file: StoredFile) => {
  problem.value = '';
  try {
    await downloadFile(file);
  } catch {
    problem.value = "The download didn't work. Please try again.";
  }
};
</script>

<template>
  <div>
    <div v-if="isMe" class="mb-5 flex flex-wrap items-center justify-between gap-3">
      <p class="max-w-prose text-app-muted">The work you are proud of. You choose who sees it in <NuxtLink :to="{ query: { tab: 'privacy' } }" class="font-medium text-app-link underline underline-offset-4">Privacy</NuxtLink>.</p>
      <button type="button" class="pill-primary gap-2 !px-5" @click="adding = true"><AppIcon name="plus" class="!size-4" />Add work</button>
    </div>
    <AppAlert :message="problem" class="mb-4" />
    <AppLoad :data="items" :error="error" what="the portfolio" @retry="refresh()">
      <ul v-if="items?.length" class="divide-y divide-app-line rounded-xl bg-app-card">
        <li v-for="item in items" :key="item.uuid" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-4 sm:px-6">
          <span class="grid size-11 shrink-0 place-items-center rounded-lg bg-app-raised text-app-link"><AppIcon name="briefcase" /></span>
          <div class="min-w-0 flex-1">
            <button type="button" class="block min-h-8 max-w-full break-words text-left font-medium underline-offset-4 hover:underline" :title="`Download ${item.file.name}`" @click="download(item.file)">{{ item.file.name }}</button>
            <p v-if="item.note" class="whitespace-pre-line break-words">{{ item.note }}</p>
            <p class="mt-0.5 text-sm text-app-muted">{{ fileSize(item.file.size_bytes) }}, added {{ longDate(item.created_at) }}</p>
          </div>
          <div class="flex">
            <button v-if="isMe" type="button" class="app-icon-button" :aria-label="`Edit the note of ${item.file.name}`" @click="editing = item"><AppIcon name="edit" class="!size-4" /></button>
            <button v-if="canRemove" type="button" class="app-icon-button" :aria-label="`Remove ${item.file.name}`" @click="removing = item"><AppIcon name="trash" class="!size-4" /></button>
          </div>
        </li>
      </ul>
      <p v-else class="text-app-muted">Nothing in the portfolio yet.</p>
    </AppLoad>
    <ProfilePortfolioForm v-if="adding || editing" :item="editing ?? null" @close="adding = false; editing = undefined" @saved="saved" />
    <AppConfirm v-if="removing" title="Remove from the portfolio?" button="Remove" :action="remove" @close="removing = undefined">{{ removing.file.name }} will no longer show in the portfolio.</AppConfirm>
  </div>
</template>
