<script setup lang="ts">
import type { Group } from '~/api/types';

const user = useUser();
const { data, error, refresh } = useApi<Group[]>('/api/groups');
const active = computed(() => data.value?.filter((group) => group.is_active));
</script>

<template>
  <HomeWidget title="Groups" icon="users" :count="active?.length">
    <template #action>
      <NuxtLink v-if="isOfficeRole(user?.role)" to="/groups?new=1" class="app-icon-button" aria-label="Add group"><AppIcon name="plus" /></NuxtLink>
    </template>
    <AppLoad :data="active" :error="error" what="groups" @retry="refresh()">
      <p v-if="!active?.length" class="py-2 text-sm text-app-muted">{{ isOfficeRole(user?.role) ? 'No groups yet.' : "You aren't in a group yet." }}</p>
      <ul v-else class="divide-y divide-app-line text-sm">
        <li v-for="group in active" :key="group.uuid">
          <NuxtLink to="/groups" class="block py-2.5 hover:text-app-link"><span class="block font-medium">{{ group.name }}</span><span class="text-app-muted">{{ group.members_count }} {{ group.members_count === 1 ? 'member' : 'members' }}</span></NuxtLink>
        </li>
      </ul>
    </AppLoad>
  </HomeWidget>
</template>
