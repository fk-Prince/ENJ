<script setup lang="ts">
defineProps<{ person: { initials: string; photo_url: string | null } }>();
</script>

<template>
  <img v-if="person.photo_url" :src="person.photo_url" alt="" width="96" height="96" class="shrink-0 rounded-full object-cover" />
  <span v-else class="grid shrink-0 place-items-center rounded-full font-semibold" aria-hidden="true">{{ person.initials }}</span>
</template>
