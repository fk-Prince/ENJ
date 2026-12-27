<script setup lang="ts">
import type { Curriculum } from '~/api/types';

/** Every course of the program the student is in now, and which are done. */
definePageMeta({ layout: 'portal' });
useSeoMeta({ title: 'Program curriculum | ENJ Universal Skills Development Institute' });

const { data, error, refresh } = useApi<Curriculum>('/api/own-curriculum');
const today = useToday();
/** Nobody has to look for "To take again" when there is none. */
const legend = computed(() => Object.entries(COURSE_STATUSES).filter(([status]) => status !== 'failed' || data.value?.courses.some((item) => item.status === 'failed')).map(([, look]) => look));
</script>

<template>
  <AppLoad :data="data" :error="error" what="your program" @retry="refresh()">
    <h1 class="mb-4 text-2xl font-semibold leading-tight lg:sr-only">Program curriculum</h1>
    <p v-if="!data?.program" class="rounded-lg bg-app-card px-5 py-4 text-app-muted">No enrollment yet. Your program shows up here after the school approves it.</p>
    <template v-else>
      <PortalCard :title="data.program.name" :detail="`As of ${fullDate(today)}`">
        <p v-if="data.units" class="px-5 py-4 tabular-nums">Total units: <strong class="font-semibold">{{ data.units.required }}</strong> required, <strong class="font-semibold">{{ data.units.taken }}</strong> taken, <strong class="font-semibold">{{ data.units.needed }}</strong> needed</p>
      </PortalCard>
      <ul class="flex flex-wrap justify-end gap-x-5 gap-y-1 py-4 text-sm" aria-label="What the marks mean">
        <li v-for="look in legend" :key="look.label" class="flex items-center gap-1.5"><AppIcon :name="look.icon" class="!size-[1.125rem]" :class="look.color" />{{ look.label }}</li>
      </ul>
      <section aria-label="Courses" class="rounded-lg bg-app-card p-3 shadow-[0_1px_4px_rgb(8_30_54/0.08)]">
        <p v-if="!data.courses.length" class="px-2 py-2 text-sm text-app-muted">This program has no courses yet.</p>
        <table v-else class="w-full text-left text-sm">
          <thead class="bg-app-raised text-app-muted">
            <tr>
              <th scope="col" class="rounded-l px-4 py-2.5 font-medium">Course</th>
              <th scope="col" class="px-4 py-2.5 font-medium max-md:hidden">Needs first</th>
              <th scope="col" class="rounded-r px-4 py-2.5 text-right font-medium">Units</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-app-line">
            <tr v-for="item in data.courses" :key="item.uuid">
              <td class="px-4 py-3">
                <span class="flex items-start gap-3">
                  <AppIcon :name="COURSE_STATUSES[item.status].icon" :class="COURSE_STATUSES[item.status].color" />
                  <span class="min-w-0 break-words"><span class="sr-only">{{ COURSE_STATUSES[item.status].label }}: </span><span class="font-medium">{{ item.title }}</span><span class="block text-app-muted">{{ item.code }}</span><span v-if="item.prerequisites.length" class="block text-app-muted md:hidden">Needs {{ item.prerequisites.join(', ') }} first</span></span>
                </span>
              </td>
              <td class="px-4 py-3 text-app-muted max-md:hidden">{{ item.prerequisites.join(', ') || 'Nothing' }}</td>
              <td class="px-4 py-3 text-right tabular-nums">{{ item.units }}</td>
            </tr>
          </tbody>
        </table>
      </section>
    </template>
  </AppLoad>
</template>
