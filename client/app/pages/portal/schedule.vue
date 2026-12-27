<script setup lang="ts">
/** When and where the classes of a term are. The lessons are in the eLMS. */
definePageMeta({ layout: 'portal' });
useSeoMeta({ title: 'Class schedule | ENJ Universal Skills Development Institute' });

const day = ref(0);
const days = [{ value: 0, label: 'All days' }, ...DAY_NAMES.map((label, index) => ({ value: index + 1, label }))];
</script>

<template>
  <PortalPage title="Class schedule" can-print>
    <template #filters><AppCombobox v-model="day" label="Day" :items="days" class="w-full sm:w-44" /></template>
    <template #default="{ enrollment }">
      <section aria-label="Classes" class="rounded-lg bg-app-card shadow-[0_1px_4px_rgb(8_30_54/0.08)]">
        <PortalTimes :times="classTimes(enrollment.classes, day)" :show-day="!day" :empty="day ? `No classes on ${DAY_NAMES[day - 1]}.` : 'No subjects yet.'" />
        <p v-if="enrollment.classes.length" class="border-t border-app-line px-7 py-3 text-sm text-app-muted">{{ counted(enrollment.classes.length, 'subject', 'subjects') }}, {{ counted(enrollment.classes.reduce((sum, { course }) => sum + course.units, 0), 'unit', 'units') }}</p>
      </section>
    </template>
  </PortalPage>
</template>
