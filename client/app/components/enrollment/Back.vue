<script setup lang="ts">
/** Back to the list, with the tab and filters it had. */
const list = useState('enrollment-list', () => '/admin/enrollment');
</script>

<template>
  <NuxtLink :to="list" class="-ml-2 inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline"><AppIcon name="left" class="!size-3.5" />Enrollment</NuxtLink>
</template>
