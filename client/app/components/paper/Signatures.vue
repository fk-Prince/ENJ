<script setup lang="ts">
/** Two lines to sign on. */
defineProps<{ statement: string; people: { name: string; who: string }[] }>();
</script>

<template>
  <footer class="pt-[5mm] [break-inside:avoid]">
    <p>{{ statement }}</p>
    <div class="grid grid-cols-2 gap-[14mm] pt-[14mm]">
      <div v-for="{ name, who } in people" :key="name" class="border-t border-black pt-[1.5mm]"><p class="font-semibold [overflow-wrap:anywhere]">{{ name }}</p><p>{{ who }}</p></div>
    </div>
  </footer>
</template>
