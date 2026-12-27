<script setup lang="ts">
import type { ClassSchedule } from '~/api/types';

/** The classes someone teaches or takes, with when and where. */
export interface PaperClass { key: string; code: string; title: string; /** Under the title. */ note?: string | null; class: string; units: number; schedules?: ClassSchedule[] }
const props = defineProps<{ title: string; items: PaperClass[]; empty: string; /** What one row is. */ one: string; many: string }>();
const units = computed(() => props.items.reduce((sum, item) => sum + item.units, 0));
</script>

<template>
  <section class="mt-[5mm]">
    <PaperHeading class="border-b-0">{{ title }}</PaperHeading>
    <table class="paper-table">
      <thead>
        <tr>
          <th scope="col" class="w-[23mm]">Course code</th>
          <th scope="col">Course</th>
          <th scope="col" class="w-[13mm]">Class</th>
          <th scope="col" class="w-[13mm] text-right">Units</th>
          <th scope="col" class="w-[47mm]">Schedule</th>
          <th scope="col" class="w-[25mm]">Room</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in items" :key="item.key">
          <td>{{ item.code }}</td>
          <td class="font-medium">{{ item.title }}<span v-if="item.note" class="block font-normal text-neutral-700">{{ item.note }}</span></td>
          <td>{{ item.class }}</td>
          <td class="text-right tabular-nums">{{ item.units }}</td>
          <template v-if="item.schedules?.length">
            <td class="tabular-nums"><p v-for="(group, index) in scheduleGroups(item.schedules)" :key="index">{{ group.when }}</p></td>
            <td><p v-for="(group, index) in scheduleGroups(item.schedules)" :key="index">{{ group.room ?? 'No room' }}</p></td>
          </template>
          <td v-else colspan="2" class="text-neutral-700">No schedule yet</td>
        </tr>
        <tr v-if="!items.length"><td colspan="6" class="text-neutral-700">{{ empty }}</td></tr>
        <tr v-else class="font-semibold">
          <td colspan="3">Total, {{ counted(items.length, one, many) }}</td>
          <td class="text-right tabular-nums">{{ units }}</td>
          <td colspan="2">{{ counted(units, 'hour', 'hours') }} a week</td>
        </tr>
      </tbody>
    </table>
  </section>
</template>
