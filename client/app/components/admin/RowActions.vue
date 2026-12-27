<script setup lang="ts">
/** The buttons of a row in a table. Others go in the slot. */
defineProps<{ name: string }>();
defineEmits<{ edit: []; remove: [] }>();
</script>

<template>
  <div class="flex flex-wrap items-center gap-1">
    <button type="button" class="app-icon-button" title="Edit" :aria-label="`Edit ${name}`" @click="$emit('edit')"><AppIcon name="edit" class="!size-4" /></button>
    <slot />
    <button type="button" class="app-icon-button" title="Delete" :aria-label="`Delete ${name}`" @click="$emit('remove')"><AppIcon name="trash" class="!size-4" /></button>
  </div>
</template>
