<script setup lang="ts">
const route = useRoute();
const user = useUser();
/** Super admins have one menu, so the admin area looks like the rest. Undefined is the layout the page asks for. */
const layout = computed(() => (route.meta.layout && user.value?.role === 'super_admin' ? 'app' : undefined));
</script>

<template>
  <NuxtRouteAnnouncer />
  <NuxtLayout :name="layout">
    <NuxtPage />
  </NuxtLayout>
  <AppToasts />
</template>
