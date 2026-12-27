<script setup lang="ts">
definePageMeta({ layout: 'admin' });

const uuid = String(useRoute().params.uuid);
const { schools, data, error, load } = useSchools();
const { isFresh, reload } = useFresh(() => load(true), error);
const school = computed(() => schools.value.find((item) => isSameId(item.uuid, uuid)));
useSeoMeta({ title: () => `${school.value?.name ?? 'School'} | ENJ Universal Skills Development Institute` });
</script>

<template>
  <SchoolWizard v-if="school && isFresh" :school="school" />
  <AppLoad v-else :data="isFresh && data" :error="error" what="this school" class="mt-4" @retry="reload()">
    <h1 class="flex min-h-11 items-center text-2xl font-semibold">School not found</h1>
    <p class="mt-2 text-app-muted">It may be deleted. <NuxtLink to="/admin/schools" class="font-medium text-app-link underline underline-offset-4">Go to Schools</NuxtLink></p>
  </AppLoad>
</template>
