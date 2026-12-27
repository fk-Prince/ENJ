<script setup lang="ts">
import type { Settings } from '~/api/types';

const { settings, change, saving, message } = useSettings();
const choices: { id: keyof Settings['privacy']; label: string; hint: string }[] = [
  { id: 'listed', label: 'Show me to classmates', hint: 'When off, you are not in the list of people to add as a friend.' },
  { id: 'friend_requests', label: 'Allow friend requests', hint: 'When off, nobody can ask to be your friend.' },
  { id: 'messages', label: 'Allow messages', hint: 'When off, only teachers and admins can write to you.' },
  { id: 'show_portfolio', label: 'Show my portfolio', hint: 'To your classmates, teachers and friends.' },
  { id: 'show_photos', label: 'Show my photos', hint: 'To your classmates, teachers and friends.' },
];
</script>

<template>
  <div v-if="settings" class="grid max-w-3xl gap-5">
    <AppAlert :message="message" />
    <section class="app-card sm:px-6" aria-label="Privacy">
      <p class="text-pretty text-sm text-app-muted">Your own teachers, your parents and the school's admins always see your whole profile. Your messages and your locker are only for you.</p>
      <div class="mt-2 divide-y divide-app-line">
        <AppToggle v-for="item in choices" :key="item.id" :on="settings.privacy[item.id]" :label="item.label" :hint="item.hint" :disabled="saving" @change="change({ privacy: { [item.id]: $event } })" />
      </div>
    </section>
  </div>
</template>
