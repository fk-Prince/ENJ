<script setup lang="ts">
// Stand-in for menu pages that don't have their own file yet.
// Adding e.g. pages/courses.vue automatically replaces it for /courses.
definePageMeta({
  layout: 'app',
  // After the login check, so visitors who are not logged in still get the landing page.
  middleware: (to) => {
    if (![...appNav, appHelp].some((item) => item.to === to.path)) return abortNavigation(createError({ statusCode: 404 }));
  },
});

const route = useRoute();
const label = [...appNav, appHelp].find((item) => item.to === route.path)?.label ?? 'Page';

useSeoMeta({ title: `${label} | ENJ Universal Skills Development Institute` });
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">{{ label }}</h1>
    <p class="mt-3 text-app-muted">This page isn't ready yet.</p>
    <NuxtLink to="/home" class="pill-primary mt-6">Back to home</NuxtLink>
  </div>
</template>
