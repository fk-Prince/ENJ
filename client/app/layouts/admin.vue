<script setup lang="ts">
/** The admin area, for everyone who works in the office. */
const user = useUser();
const nav = computed(() => adminNavFor(user.value?.role));
</script>

<template>
  <AppArea area="admin" label="Admin" :nav="nav"><slot /></AppArea>
</template>
