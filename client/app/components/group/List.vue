<script setup lang="ts">
import type { Group } from '~/api/types';

/** The groups someone may see. The office adds and changes them. */
const route = useRoute();
const user = useUser();
const isOffice = computed(() => isOfficeRole(user.value?.role));
const { data, error, refresh } = useApi<Group[]>('/api/groups');
const { hasMany } = useSchools();

const opened = ref<string[]>([]);
const onToggle = (event: Event, uuid: string) => {
  const isOpen = (event.target as HTMLDetailsElement).open;
  opened.value = isOpen ? [...opened.value, uuid] : opened.value.filter((item) => item !== uuid);
};

/** Not set: closed. Null: a new group. */
const editing = ref<Group | null>();
const saved = async () => {
  const uuid = editing.value?.uuid;
  useToast().success(uuid ? 'Saved the group.' : 'Added the group.');
  editing.value = undefined;
  await refresh();
  if (uuid) await refreshNuxtData(`/api/groups/${uuid}`);
};

onMounted(() => {
  if (route.query.new === undefined) return;
  if (isOffice.value) editing.value = null;
  void navigateTo(route.path, { replace: true });
});
</script>

<template>
  <div>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-4">
      <h1 class="text-2xl font-semibold">Groups</h1>
      <button v-if="isOffice" type="button" class="pill-primary gap-2 !px-5" @click="editing = null"><AppIcon name="plus" class="!size-4" />Add group</button>
    </div>

    <AppLoad :data="data" :error="error" what="groups" class="mt-6" @retry="refresh()">
      <div v-if="data?.length" class="mt-6 divide-y divide-app-line overflow-hidden rounded-xl bg-app-card">
        <details v-for="group in data" :key="group.uuid" class="group" @toggle="onToggle($event, group.uuid)">
          <summary class="flex min-h-16 cursor-pointer list-none items-center gap-4 px-4 py-3 transition-colors hover:bg-app-raised sm:px-6 [&::-webkit-details-marker]:hidden">
            <span class="min-w-0 flex-1">
              <span class="font-semibold">{{ group.name }}</span>
              <span v-if="!group.is_active" class="ml-2 rounded-full bg-app-raised px-2.5 py-0.5 text-xs font-medium text-app-muted">Inactive</span>
              <span v-if="hasMany || (isOffice && !group.can_edit)" class="ml-2 text-sm text-app-muted">{{ group.school?.name ?? 'All schools' }}</span>
              <span v-if="group.description" class="block text-sm text-app-muted">{{ group.description }}</span>
            </span>
            <span class="shrink-0 text-sm tabular-nums text-app-muted">{{ group.members_count }} {{ group.members_count === 1 ? 'member' : 'members' }}</span>
            <AppIcon name="down" class="!size-4 transition-transform duration-200 group-open:rotate-180" />
          </summary>
          <div v-if="opened.includes(group.uuid)" class="px-4 pb-5 pt-2 sm:px-6">
            <GroupMembers :uuid="group.uuid" />
            <button v-if="group.can_edit" type="button" class="app-button mt-5" :aria-label="`Edit ${group.name}`" @click="editing = group">Edit group</button>
          </div>
        </details>
      </div>
      <p v-else class="app-card mt-6 text-app-muted">{{ isOffice ? 'No groups yet. Use Add group to make the first one.' : "You aren't in a group yet. An admin can add you." }}</p>
    </AppLoad>

    <GroupForm v-if="editing !== undefined" :group="editing" @close="editing = undefined" @saved="saved" />
  </div>
</template>
