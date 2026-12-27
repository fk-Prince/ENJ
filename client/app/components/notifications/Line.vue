<script setup lang="ts">
import type { Notification } from '~/api/types';

/** Who it is from, what happened and when. */
defineProps<{ item: Notification }>();
</script>

<template>
  <span class="flex min-w-0 flex-1 items-center gap-3">
    <AppAvatar v-if="item.person" :person="item.person" class="size-10 bg-app-raised text-sm" />
    <span v-else class="grid size-10 shrink-0 place-items-center rounded-full bg-app-raised"><AppIcon name="bell" class="!size-4" /></span>
    <span class="min-w-0 flex-1" :class="item.read_at ? '' : 'font-semibold'">
      <span v-if="item.person" class="block truncate">{{ item.person.name }}</span>
      <span class="line-clamp-2 break-words">{{ item.text }}</span>
      <span class="block text-xs font-normal text-app-muted">{{ timeAgo(item.created_at) }}</span>
    </span>
    <span v-if="!item.read_at" class="shrink-0 rounded-full bg-accent-500 px-2.5 py-0.5 text-xs font-semibold text-secondary-900">New</span>
  </span>
</template>
