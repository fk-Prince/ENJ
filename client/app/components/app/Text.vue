<script setup lang="ts">
/** Text people typed. Keeps their line breaks and makes web addresses clickable. */
const props = defineProps<{ text: string }>();
const parts = computed(() => props.text.split(/(https?:\/\/[^\s<>"]*[^\s<>".,;:!?)])/g));
</script>

<template>
  <p class="whitespace-pre-line break-words leading-relaxed"><template v-for="(part, index) in parts" :key="index"><a v-if="index % 2" :href="part" target="_blank" rel="noopener noreferrer" class="text-app-link underline underline-offset-4">{{ part }}</a><template v-else>{{ part }}</template></template></p>
</template>
