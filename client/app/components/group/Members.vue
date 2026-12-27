<script setup lang="ts">
import type { Group } from '~/api/types';

const props = defineProps<{ uuid: string }>();
const { data, error, refresh } = useApi<Group>(`/api/groups/${props.uuid}`);
</script>

<template>
  <AppLoad :data="data" :error="error" what="the members" @retry="refresh()">
    <ul v-if="data?.members?.length" class="flex flex-wrap gap-x-6 gap-y-3">
      <li v-for="person in data.members" :key="person.uuid" class="flex items-center gap-3 text-sm">
        <AppAvatar :person="person" class="size-9 bg-app-raised text-xs" />
        <span><NuxtLink :to="userPath(person.uuid)" class="-my-2.5 block py-2.5 font-medium underline-offset-4 hover:underline">{{ person.name }}</NuxtLink><span class="block text-app-muted">{{ person.detail }}</span></span>
      </li>
    </ul>
    <p v-else class="text-sm text-app-muted">Nobody is in this group yet.</p>
  </AppLoad>
</template>
