<script setup lang="ts">
import type { MessageFile } from '~/api/types';

/** Pictures are shown, recordings and videos can be played right here. Documents are downloaded. */
defineProps<{ files: MessageFile[] }>();
</script>

<template>
  <ul class="grid gap-3">
    <li v-for="file in files" :key="file.uuid">
      <a v-if="file.kind === 'image'" :href="file.url" target="_blank" rel="noopener" class="inline-block" :aria-label="`Open ${file.name}`"><img :src="file.url" alt="" class="max-h-80 max-w-full rounded-lg" /></a>
      <a v-else-if="file.kind === 'file'" :href="file.url" :download="file.name" class="inline-flex min-h-11 max-w-full items-center gap-2 text-sm font-medium text-app-link underline-offset-4 hover:underline"><AppIcon name="file" class="!size-4" /><span class="min-w-0 break-words">{{ file.name }}</span><span class="shrink-0 font-normal text-app-muted">{{ fileSize(file.size_bytes) }}</span></a>
      <template v-else>
        <p class="break-words text-sm text-app-muted">{{ file.name }}</p>
        <audio v-if="file.kind === 'audio'" :src="file.url" controls preload="metadata" :aria-label="file.name" class="mt-1 w-full max-w-md" />
        <video v-else :src="file.url" controls preload="metadata" :aria-label="file.name" class="mt-1 max-h-80 max-w-full rounded-lg" />
      </template>
    </li>
  </ul>
</template>
