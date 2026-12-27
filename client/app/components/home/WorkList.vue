<script setup lang="ts">
/** The card around "Due" and "To grade". */
defineProps<{ title: string; count?: number; more?: boolean }>();
const id = useId();
</script>

<template>
  <section :aria-labelledby="id" class="overflow-hidden rounded-xl bg-app-card">
    <div class="flex min-h-14 items-center gap-2.5 px-5 pt-1 sm:px-6">
      <h2 :id="id" class="text-lg font-semibold">{{ title }}</h2>
      <span v-if="count" class="text-sm tabular-nums text-app-muted">{{ count }}</span>
      <NuxtLink v-if="more" to="/assignments" class="ml-auto flex min-h-11 items-center text-sm font-medium text-app-link underline-offset-4 hover:underline">See all</NuxtLink>
    </div>
    <slot />
  </section>
</template>
