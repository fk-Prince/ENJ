<script setup lang="ts">
/** Asks before a student is taken out of a class. */
defineProps<{ name: string; from?: string; action: () => Promise<unknown> }>();
defineEmits<{ close: [] }>();
</script>

<template>
  <AppConfirm :title="from ? `Remove from ${from}?` : 'Remove student?'" button="Remove" :action="action" @close="$emit('close')">{{ name }} will no longer see this course. Their progress and grades are kept, and come back if you enroll them again.</AppConfirm>
</template>
