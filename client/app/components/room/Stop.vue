<script setup lang="ts">
/** Asks before making a room inactive. */
defineProps<{ name: string; action: () => Promise<unknown> }>();
defineEmits<{ close: [] }>();
</script>

<template>
  <AppConfirm title="Make room inactive?" button="Make inactive" safe :action="action" @close="$emit('close')">"{{ name }}" moves to the Inactive tab, and new classes can't choose it. Its chairs are kept, and you can make it active again at any time.</AppConfirm>
</template>
