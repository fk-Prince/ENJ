<script setup lang="ts">
import type { NuxtError } from '#app';
import logo from '~/assets/images/enj-logo.png';

const props = defineProps<{ error: NuxtError }>();
const isMissing = computed(() => props.error.statusCode === 404);
const title = computed(() => (isMissing.value ? "This page doesn't exist" : 'Something went wrong'));
useSeoMeta({ title: () => `${title.value} | ENJ Universal Skills Development Institute` });

// The landing page sends logged-in people on to Home.
const goBack = () => clearError({ redirect: '/' });
</script>

<template>
  <main class="grid min-h-svh place-items-center bg-page px-6 py-12 text-center">
    <div class="max-w-md">
      <img :src="logo" alt="" width="308" height="301" class="mx-auto h-28 w-auto" />
      <h1 class="mt-8 text-balance text-2xl font-semibold">{{ title }}</h1>
      <p class="mt-3 text-pretty leading-relaxed text-secondary-700">{{ isMissing ? 'The address may be wrong, or the page was removed.' : 'Please go back and try again. If it keeps happening, tell the school.' }}</p>
      <button type="button" class="pill-primary mt-8" @click="goBack">Back to home</button>
    </div>
  </main>
</template>
