<script setup lang="ts">
/** Asks before making a program inactive. */
defineProps<{ name: string; action: () => Promise<unknown> }>();
defineEmits<{ close: [] }>();
</script>

<template>
  <AppConfirm title="Make program inactive?" button="Make inactive" safe :action="action" @close="$emit('close')">"{{ name }}" moves to the Inactive tab, and new courses can't be added to it. Its courses stay as they are, and you can make it active again at any time.</AppConfirm>
</template>
