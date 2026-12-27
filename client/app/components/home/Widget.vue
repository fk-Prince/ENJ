<script setup lang="ts">
import type { IconName } from '~/components/app/Icon.vue';

defineProps<{ title: string; icon: IconName; count?: number }>();
</script>

<template>
  <section :aria-label="title" class="app-card flex flex-col">
    <div class="flex min-h-11 items-center gap-2.5">
      <AppIcon :name="icon" class="text-app-link" />
      <h3 class="font-semibold">{{ title }}</h3>
      <span v-if="count" class="text-sm tabular-nums text-app-muted">{{ count }}</span>
      <span class="-mr-2 ml-auto"><slot name="action" /></span>
    </div>
    <div class="mt-1 max-h-72 flex-1 overflow-y-auto"><slot /></div>
  </section>
</template>
