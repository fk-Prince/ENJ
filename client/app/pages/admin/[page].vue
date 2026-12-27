<script setup lang="ts">
// Stand-in for pages in the menu of super admins that don't have their own file yet.
const findItem = (path: string) => superNav.find((item) => item.to === path);
definePageMeta({
  layout: 'admin',
  middleware: (to) => {
    if (!superNav.some((item) => item.to === to.path)) return abortNavigation(createError({ statusCode: 404 }));
  },
});

const label = findItem(useRoute().path)?.label ?? 'Page';
useSeoMeta({ title: `${label} | ENJ Universal Skills Development Institute` });
</script>

<template>
  <div>
    <h1 class="flex min-h-11 items-center text-2xl font-semibold">{{ label }}</h1>
    <p class="mt-2 text-app-muted">This page isn't ready yet.</p>
  </div>
</template>
