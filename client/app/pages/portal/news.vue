<script setup lang="ts">
import type { Announcement } from '~/api/types';

/** Every announcement, the newest first. */
definePageMeta({ layout: 'portal' });
useSeoMeta({ title: 'News | ENJ Universal Skills Development Institute' });
const { data, error, refresh } = useApi<Announcement[]>('/api/announcements');
</script>

<template>
  <div>
    <h1 class="mb-4 text-2xl font-semibold leading-tight">News</h1>
    <AppLoad :data="data" :error="error" what="the news" @retry="refresh()">
      <p v-if="!data?.length" class="rounded-lg bg-app-card px-5 py-4 text-app-muted">No news yet.</p>
      <div v-else class="space-y-4">
        <PortalCard v-for="item in data" :key="item.uuid" :title="item.title" :detail="longDate(item.published_at)">
          <p class="max-w-[80ch] whitespace-pre-line break-words px-5 py-4 leading-relaxed">{{ item.body }}</p>
        </PortalCard>
      </div>
    </AppLoad>
  </div>
</template>
