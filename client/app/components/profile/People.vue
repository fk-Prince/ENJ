<script setup lang="ts">
import type { Person } from '~/api/types';

/** A short list of people inside a card. */
defineProps<{ people: Person[] }>();
defineSlots<{ action?: (props: { person: Person }) => unknown }>();
</script>

<template>
  <ul class="divide-y divide-app-line text-sm">
    <li v-for="person in people" :key="person.uuid" class="flex items-center gap-3 py-2.5">
      <AppAvatar :person="person" class="size-10 bg-app-raised text-sm" />
      <span class="min-w-0 flex-1">
        <NuxtLink :to="userPath(person.uuid)" class="-my-2.5 block break-words py-2.5 font-medium underline-offset-4 hover:underline">{{ person.name }}</NuxtLink>
        <span class="block text-app-muted">{{ person.detail }}</span>
      </span>
      <slot name="action" :person="person" />
    </li>
  </ul>
</template>
