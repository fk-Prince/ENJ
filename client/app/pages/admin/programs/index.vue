<script setup lang="ts">
import type { Program } from '~/api/types';

definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Programs | ENJ Universal Skills Development Institute' });

const { data, error, refresh } = useApi<Program[]>('/api/programs');
const { stopping, stop, toggle } = useActive<Program>('/api/programs', ({ name }) => name, refresh);

const shown = ref<'all' | 'active' | 'inactive'>('all');
const all = computed(() => data.value ?? []);
const inTab = (tab: typeof shown.value) => all.value.filter(({ is_active }) => tab === 'all' || is_active === (tab === 'active'));
const tabs = computed(() => ([['all', 'All'], ['active', 'Active'], ['inactive', 'Inactive']] as const).map(([id, label]) => ({ id, label, count: inTab(id).length })));
const visible = computed(() => inTab(shown.value));
</script>

<template>
  <div>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-4">
      <h1 class="text-2xl font-semibold">Programs</h1>
      <NuxtLink to="/admin/programs/new" class="pill-primary gap-2 !px-5"><AppIcon name="plus" class="!size-4" />Add program</NuxtLink>
    </div>
    <p class="mt-2 max-w-prose text-pretty text-app-muted">Everything ENJ offers. Open a program to see and add its courses.</p>
    <AppLoad :data="data" :error="error" what="programs" class="mt-6" @retry="refresh()">
      <template v-if="all.length">
        <AppPillTabs v-model="shown" :tabs="tabs" label="Status" panel="programs" class="mt-6" />
        <div id="programs" role="tabpanel" :aria-labelledby="`tab-${shown}`" class="mt-5 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
          <ProgramCard v-for="program in visible" :key="program.uuid" :program="program" @toggle="toggle(program)" />
          <p v-if="!visible.length" class="app-card text-app-muted md:col-span-full">No {{ shown }} programs.</p>
        </div>
      </template>
      <p v-else class="app-card mt-6 text-app-muted">No programs yet. Use Add program to make the first one.</p>
    </AppLoad>

    <ProgramStop v-if="stopping" :name="stopping.name" :action="stop" @close="stopping = undefined" />
  </div>
</template>
