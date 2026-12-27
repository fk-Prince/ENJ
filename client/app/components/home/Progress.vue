<script setup lang="ts">
defineProps<{ done: number; total: number; label: string }>();
</script>

<template>
  <div class="flex items-center gap-3 text-sm tabular-nums">
    <div role="progressbar" :aria-valuenow="done" aria-valuemin="0" :aria-valuemax="total" :aria-valuetext="`${done} of ${total} modules`" :aria-label="`Progress in ${label}`" class="h-1.5 flex-1 overflow-hidden rounded-full bg-secondary-400/40">
      <div class="h-full rounded-full bg-accent-500" :style="{ width: `${(done / total) * 100}%` }" />
    </div>
    {{ done }} of {{ total }} modules
  </div>
</template>
