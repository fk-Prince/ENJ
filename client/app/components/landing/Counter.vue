<script setup lang="ts">
import notes from '~/assets/images/counter-notes-1600.webp';

// Only confirmed facts. Swap in live course and teacher counts once the backend has them.
const facts = [
  { value: '2019', label: 'Year established' },
  { value: '3', label: 'Programs: senior high, college, tech-voc' },
];
</script>

<template>
  <section aria-label="ENJ at a glance" class="relative isolate overflow-hidden bg-secondary-800 px-6 py-24 text-white">
    <img :src="notes" alt="" width="1600" height="1067" loading="lazy" class="absolute inset-0 -z-10 size-full object-cover" />
    <div class="absolute inset-0 -z-10 bg-secondary-900/75" />
    <dl class="mx-auto grid max-w-[52rem] gap-12 text-center sm:grid-cols-2">
      <div v-for="fact in facts" :key="fact.label" class="flex flex-col-reverse justify-end gap-2">
        <dt class="mx-auto max-w-[15rem] text-balance">{{ fact.label }}</dt>
        <dd class="text-6xl tabular-nums">{{ fact.value }}</dd>
      </div>
    </dl>
  </section>
</template>
