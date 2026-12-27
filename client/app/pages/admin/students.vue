<script setup lang="ts">
definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Students | ENJ Universal Skills Development Institute' });

const importing = ref(false);
/** Loads the accounts again after a list was imported. */
const version = ref(0);
</script>

<template>
  <div>
    <div class="mb-5 flex min-h-11 flex-wrap items-center justify-between gap-4">
      <h1 class="text-2xl font-semibold">Students and parents</h1>
      <button type="button" class="app-button gap-2" @click="importing = true"><AppIcon name="upload" class="!size-4" />Import a list</button>
    </div>
    <PeopleAccounts :key="version" :roles="['student', 'parent']" />

    <EnrollmentImport v-if="importing" @close="importing = false" @saved="version++" />
  </div>
</template>
