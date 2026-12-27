<script setup lang="ts">
defineProps<{ to: string; title: string; detail: string }>();
</script>

<template>
  <NuxtLink :to="to" class="flex min-h-16 items-center gap-4 px-5 py-3 text-sm transition-colors hover:bg-app-raised focus-visible:-outline-offset-4 sm:px-6">
    <span class="min-w-0 flex-1">
      <span class="block break-words text-[0.9375rem] font-medium">{{ title }}</span>
      <span class="block break-words text-app-muted">{{ detail }}</span>
    </span>
    <span class="shrink-0 text-right"><slot /></span>
    <AppIcon name="right" class="!size-4 shrink-0 text-app-muted" />
  </NuxtLink>
</template>
