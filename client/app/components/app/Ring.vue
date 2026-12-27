<script setup lang="ts">
/** A ring that fills up. The slot is the text in the middle. */
defineProps<{ percent: number; label: string; small?: boolean }>();
</script>

<template>
  <div role="img" :aria-label="label" class="relative grid shrink-0 place-items-center" :class="small ? 'size-6' : 'size-24'">
    <svg viewBox="0 0 36 36" class="absolute inset-0 -rotate-90" fill="none" :stroke-width="small ? 7 : 3.5" aria-hidden="true">
      <circle cx="18" cy="18" r="14" pathLength="100" class="stroke-app-line" />
      <circle v-if="percent > 0" cx="18" cy="18" r="14" pathLength="100" class="stroke-primary-400 transition-[stroke-dasharray] duration-500 ease-out-expo motion-reduce:transition-none" :stroke-dasharray="`${Math.min(percent, 100)} 100`" />
    </svg>
    <span v-if="!small" class="relative font-semibold tabular-nums"><slot>{{ percent }}%</slot></span>
  </div>
</template>
