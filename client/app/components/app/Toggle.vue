<script setup lang="ts">
/** A setting that is saved as soon as you click it. The switch only moves once that worked. */
defineProps<{ on: boolean; label: string; hint: string; disabled?: boolean }>();
defineEmits<{ change: [on: boolean] }>();
const id = useId();
</script>

<template>
  <div class="flex items-center justify-between gap-5 py-4">
    <div class="min-w-0">
      <p :id="id" class="font-medium">{{ label }}</p>
      <p :id="`${id}-hint`" class="mt-0.5 text-pretty text-sm text-app-muted">{{ hint }}</p>
    </div>
    <button type="button" role="switch" :aria-checked="on" :aria-labelledby="id" :aria-describedby="`${id}-hint`" :disabled="disabled" class="grid h-11 w-14 shrink-0 place-items-center rounded-full" @click="$emit('change', !on)">
      <span class="flex h-7 w-12 items-center rounded-full border-[1.5px] p-0.5 transition-colors" :class="on ? 'border-primary-600 bg-primary-600' : 'border-app-muted bg-transparent'">
        <span class="size-5 rounded-full transition-transform duration-200 motion-reduce:transition-none" :class="on ? 'translate-x-[1.3rem] bg-white' : 'bg-app-muted'" />
      </span>
    </button>
  </div>
</template>
