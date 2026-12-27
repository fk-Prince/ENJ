<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { StoredFile } from '~/api/types';

definePageMeta({ layout: 'app' });

const user = useUser();
const tabs = resourceTabsFor(user.value?.role);
const tab = useTab(tabs);
useSeoMeta({ title: () => `${tab.value.label} | ENJ Universal Skills Development Institute` });

const { data, error, refresh } = useAsyncData(
  () => `files-${tab.value.id}`,
  () => apiRequest<{ data: StoredFile[] }>('/api/files', 'GET', { shelf: tab.value.id }).then((response) => response.data),
  { lazy: true },
);

const texts: Record<string, { intro: string; empty: string }> = {
  locker: { intro: 'Your own files. Only you can see them.', empty: 'No files yet. Use Add files to put something here.' },
  uploads: { intro: 'Files you submitted for your assignments.', empty: "You haven't submitted any files yet." },
  school: { intro: 'Files ENJ shares with every student.', empty: 'The school has not shared any files yet.' },
  catalog: { intro: 'Extra materials from your teachers. Add the ones you need to your locker.', empty: 'No extra materials yet.' },
};
// Admins share on both shelves, teachers only in the catalog.
const canShare = computed(() =>
  (isAdminRole(user.value?.role) && tab.value.id !== 'locker') || (user.value?.role === 'teacher' && tab.value.id === 'catalog'));

const message = ref('');
const undoList = shallowRef<string[]>();
const problem = ref('');
const say = (text: string, undo?: string[]) => {
  problem.value = '';
  // With an Undo button it stays on the page.
  message.value = undo ? text : '';
  undoList.value = undo;
  if (text && !undo) useToast().success(text);
};
watch(tab, () => say(''));

/** Runs the action, then shows the list as it really is, also when only a part of it worked. */
const run = async (action: () => Promise<void>) => {
  say('');
  try {
    await action();
  } catch (failure) {
    problem.value = errorText(failure);
  }
  await refresh();
};

const picker = ref<HTMLInputElement>();
const uploading = ref(false);
const MAX_FILES = 10;
const addFromComputer = async (event: Event) => {
  const input = event.target as HTMLInputElement;
  const files = [...(input.files ?? [])];
  input.value = '';
  if (!files.length) return;
  if (files.length > MAX_FILES) {
    say('');
    problem.value = `Add up to ${MAX_FILES} files at a time.`;
    return;
  }
  uploading.value = true;
  await run(async () => {
    try {
      await apiRequest('/api/locker', 'POST', { files });
    } catch (failure) {
      // The API calls them "files.0", people know them by name.
      const [field, problems] = failure instanceof ApiError ? Object.entries(failure.errors)[0] ?? [] : [];
      const name = files[Number(field?.match(/^files\.(\d+)$/)?.[1])]?.name;
      throw name ? new ApiError(`"${name}": ${problems?.[0]}`) : failure;
    }
    say(`Added ${fileCount(files.length)}.`);
  });
  uploading.value = false;
};

const removeFromLocker = (ids: string[]) => run(async () => {
  for (const id of ids) await apiRequest(`/api/locker/${id}`, 'DELETE');
  say(`Removed ${fileCount(ids.length)}.`, ids);
});
const undo = () => {
  const ids = undoList.value ?? [];
  return run(async () => {
    for (const id of ids) await apiRequest(`/api/locker/${id}`, 'PUT');
  });
};
const addToLocker = (item: StoredFile) => run(async () => {
  await apiRequest(`/api/locker/${item.uuid}`, 'PUT');
  say(`Added ${item.name} to your locker.`);
});

/** Not set: closed. Null: share new files. */
const editing = ref<StoredFile | null>();
const removing = ref<StoredFile>();
const saved = (text: string) => {
  editing.value = undefined;
  say(text);
  void refresh();
};
const unshare = async () => {
  const { uuid, name } = removing.value!;
  await apiRequest(`/api/shared-files/${uuid}`, 'DELETE');
  say(`Removed ${name}.`);
  await refresh();
};
</script>

<template>
  <div>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-4">
      <h1 class="text-2xl font-semibold">Resources</h1>
      <template v-if="tab.id === 'locker'">
        <button type="button" class="pill-primary gap-2 !px-5 disabled:opacity-60" :disabled="uploading" @click="picker?.click()">
          <AppIcon name="plus" class="!size-4" />
          {{ uploading ? 'Adding…' : 'Add files' }}
        </button>
        <input ref="picker" type="file" multiple class="hidden" aria-label="Files to add" @change="addFromComputer" />
      </template>
      <button v-else-if="canShare" type="button" class="pill-primary gap-2 !px-5" @click="editing = null"><AppIcon name="plus" class="!size-4" />Share files</button>
    </div>
    <AppPageTabs :tabs="tabs" :current="tab.id" label="Resources" class="mt-4" />

    <p class="mt-6 max-w-[65ch] text-app-muted">{{ texts[tab.id]?.intro }}</p>
    <AppAlert :message="problem" class="mt-4" />
    <div role="status">
      <p v-if="message" class="mt-4 flex min-h-11 flex-wrap items-center gap-x-4 rounded-lg bg-app-raised px-4 text-sm">
        {{ message }}
        <button v-if="undoList" type="button" class="min-h-11 font-semibold text-app-link underline underline-offset-4" @click="undo">Undo</button>
      </p>
    </div>

    <AppLoad :data="data" :error="error" what="files" class="mt-5" @retry="refresh()">
      <ResourcesTable :key="tab.id" :items="data ?? []" :selectable="tab.id === 'locker'" :empty="texts[tab.id]?.empty ?? ''" :no-course="tab.id === 'locker' ? 'No course' : 'Everyone'" class="mt-5" @remove="removeFromLocker" @problem="problem = $event">
        <template v-if="tab.id === 'catalog' || canShare" #action="{ item }">
          <div class="flex flex-wrap items-center justify-end gap-2">
            <template v-if="tab.id === 'catalog'">
              <span v-if="item.in_locker" class="inline-flex min-h-11 items-center gap-2 text-sm text-app-muted"><AppIcon name="check" class="!size-4" />In your locker</span>
              <button v-else type="button" class="app-button" :aria-label="`Add ${item.name} to locker`" @click="addToLocker(item)">Add to locker</button>
            </template>
            <span v-if="item.can_edit" class="flex">
              <button type="button" class="app-icon-button" :aria-label="`Edit ${item.name}`" @click="editing = item"><AppIcon name="edit" class="!size-4" /></button>
              <button type="button" class="app-icon-button" :aria-label="`Remove ${item.name}`" @click="removing = item"><AppIcon name="trash" class="!size-4" /></button>
            </span>
          </div>
        </template>
      </ResourcesTable>
    </AppLoad>

    <ResourcesShareForm v-if="editing !== undefined" :file="editing" :shelf="tab.id" @close="editing = undefined" @saved="saved" />
    <AppConfirm v-if="removing" title="Remove file?" button="Remove" :action="unshare" @close="removing = undefined">"{{ removing.name }}" will no longer be shared. People who saved it in their locker keep it.</AppConfirm>
  </div>
</template>
