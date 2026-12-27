<script setup lang="ts">
import type { NavTab } from '~/utils/appNav';

/** The pages of one course. A column on a wide screen, tabs on others. */
/** `query` is what else stays in the address. */
defineProps<{ tabs: NavTab[]; current: string; query: { class?: string } }>();
</script>

<template>
  <div>
    <AppPageTabs :tabs="tabs" :current="current" label="Pages of this course" :query="query" class="2xl:hidden" />
    <nav aria-label="Pages of this course" class="sticky top-4 hidden rounded-xl bg-app-card p-2 2xl:block">
      <ul class="space-y-1">
        <li v-for="tab in tabs" :key="tab.id">
          <NuxtLink :to="{ query: { ...query, tab: tab.id } }" :aria-current="tab.id === current ? 'page' : undefined" class="flex min-h-12 items-center gap-3 rounded-lg px-3 text-[0.9375rem] font-medium transition-colors" :class="tab.id === current ? 'bg-app-raised' : 'text-app-muted hover:bg-app-raised hover:text-app-ink'">
            <AppIcon :name="tab.icon" :class="tab.id === current ? 'text-app-link' : ''" />{{ tab.label }}
          </NuxtLink>
        </li>
      </ul>
    </nav>
  </div>
</template>
