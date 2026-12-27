<script setup lang="ts">
const model = defineModel<boolean>({ required: true });
defineProps<{ label: string; hint: string; error?: string }>();
</script>

<template>
  <label class="flex cursor-pointer items-start gap-3 rounded-lg border-[1.5px] border-app-line px-3.5 py-2.5">
    <input v-model="model" type="checkbox" class="app-check mt-0.5" />
    <span>
      <span class="block text-[0.8125rem] font-medium">{{ label }}</span>
      <span class="mt-0.5 block text-xs text-app-muted">{{ hint }}</span>
      <span v-if="error" role="alert" class="mt-1 block text-xs text-app-danger">{{ error }}</span>
    </span>
  </label>
</template>
