<script setup lang="ts">
import type { LocationQueryRaw } from 'vue-router';

/** `query` is what else stays in the address. */
const props = defineProps<{ tabs: { id: string; label: string; count?: number }[]; current: string; label: string; query?: LocationQueryRaw }>();

// On a phone the open tab could be off the screen.
const nav = ref<HTMLElement>();
const showCurrent = () => {
  const link = nav.value?.querySelector<HTMLElement>('[aria-current=page]');
  if (nav.value && link) nav.value.scrollLeft = link.offsetLeft - (nav.value.clientWidth - link.offsetWidth) / 2;
};
onMounted(showCurrent);
watch(() => props.current, showCurrent, { flush: 'post' });
</script>

<template>
  <nav ref="nav" :aria-label="label" class="relative -mx-4 overflow-x-auto px-4 [scrollbar-width:none] sm:mx-0 sm:px-0 [&::-webkit-scrollbar]:hidden">
    <ul class="flex min-w-max gap-7 border-b border-app-line">
      <li v-for="tab in tabs" :key="tab.id">
        <NuxtLink
          :to="{ query: { ...query, tab: tab.id } }"
          :aria-current="tab.id === current ? 'page' : undefined"
          class="-mb-px flex min-h-12 items-center gap-2 border-b-[3px] font-medium transition-colors focus-visible:-outline-offset-4"
          :class="tab.id === current ? 'border-primary-500' : 'border-transparent text-app-muted hover:text-app-ink'"
        >
          {{ tab.label }}
          <span v-if="tab.count" class="grid h-6 min-w-6 place-items-center rounded-full bg-primary-600 px-1.5 text-xs font-semibold tabular-nums text-white">{{ tab.count }}</span>
        </NuxtLink>
      </li>
    </ul>
  </nav>
</template>
