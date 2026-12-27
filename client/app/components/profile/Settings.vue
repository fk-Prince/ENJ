<script setup lang="ts">
import type { Settings } from '~/api/types';

const theme = useAppTheme();
const { settings, change, saving, message, errors } = useSettings();
const social = reactive({ ...settings.value!.social });
const isSame = computed(() => socialSites.every((site) => (social[site.id] ?? '').trim() === (settings.value!.social[site.id] ?? '')));
const saveSocial = () => change({ social: Object.fromEntries(socialSites.map((site) => [site.id, social[site.id]?.trim() || null])) as Settings['social'] });
</script>

<template>
  <div v-if="settings" class="grid max-w-3xl gap-5">
    <AppAlert v-if="!Object.keys(errors).length" :message="message" />
    <section class="app-card sm:px-6">
      <h2 class="font-semibold">Display</h2>
      <div class="divide-y divide-app-line">
        <AppToggle :on="theme === 'dark'" label="Dark colors" hint="Only on this device." @change="theme = $event ? 'dark' : 'light'" />
        <AppToggle :on="settings.display.auto_slide" label="Move the big pictures on Home by itself" hint="Every 10 seconds. When off, you use the arrows." :disabled="saving" @change="change({ display: { auto_slide: $event } })" />
        <AppToggle :on="settings.display.notification_sound" label="Sound for new notifications" hint="A short sound while the website is open." :disabled="saving" @change="change({ display: { notification_sound: $event } })" />
      </div>
    </section>
    <form class="app-card sm:p-6" novalidate @submit.prevent="saveSocial">
      <h2 class="font-semibold">Social media</h2>
      <p class="mt-1 text-sm text-app-muted">These links show on your profile. Fill in only your name on that website, not the full link.</p>
      <div class="mt-4 grid gap-x-6 gap-y-5 sm:grid-cols-2">
        <AppInput v-for="site in socialSites" :key="site.id" v-model="social[site.id]" :label="site.label" :hint="`${site.address}your-name`" :maxlength="50" autocomplete="off" autocapitalize="off" spellcheck="false" :error="errors[`social.${site.id}`]" />
      </div>
      <button type="submit" class="pill-primary mt-6 disabled:opacity-60" :disabled="saving || isSame">{{ saving ? 'Please wait…' : 'Save links' }}</button>
    </form>
  </div>
</template>
