<script setup lang="ts">
/** What went wrong. The same box everywhere. */
defineProps<{ message: string }>();
</script>

<template>
  <p v-if="message" role="alert" class="flex items-start gap-3 rounded-lg bg-danger-light px-4 py-3 text-sm text-danger">
    <AppIcon name="warning" class="mt-px !size-[1.125rem]" />
    <span class="min-w-0 break-words">{{ message }}</span>
  </p>
</template>
