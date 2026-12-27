<script setup lang="ts">
import type { OwnEnrollment } from '~/api/types';

/** A page of the student portal about one term. The bar on top has the term, and what else a page chooses or shows. */
defineProps<{ title: string; /** Has the button to print the form of the term. */ canPrint?: boolean }>();
defineSlots<{ default(props: { enrollment: OwnEnrollment }): unknown; filters?(props: { enrollment: OwnEnrollment }): unknown; end?(props: { enrollment: OwnEnrollment }): unknown }>();

const { enrollments, enrollment, chosen, error, refresh } = usePortal();
const term = computed({ get: () => enrollment.value?.uuid ?? '', set: (uuid) => { chosen.value = uuid; } });
const terms = computed(() => (enrollments.value ?? []).map(({ uuid, term: { name } }) => ({ value: uuid, label: name })));
const details = computed(() => {
  if (!enrollment.value) return '';
  const { program, year_level, academic_status, section } = enrollment.value;
  return [program.name, yearLevelText(program.level, year_level), academic_status === 'irregular' ? 'Irregular' : section && `Section ${section}`].filter(Boolean).join(', ');
});
const paper = useTemplateRef('paper');
</script>

<template>
  <AppLoad :data="enrollments" :error="error" what="your enrollment" @retry="refresh()">
    <h1 class="mb-4 text-2xl font-semibold leading-tight lg:sr-only">{{ title }}</h1>
    <template v-if="enrollment">
      <div class="flex flex-wrap items-end gap-x-6 gap-y-4 rounded-lg bg-app-card px-5 py-4 shadow-[0_1px_4px_rgb(8_30_54/0.08)]">
        <AppCombobox v-model="term" label="School year and term" :items="terms" class="w-full sm:w-64" />
        <slot name="filters" :enrollment="enrollment" />
        <div class="min-w-0 flex-1 basis-56 self-center">
          <p class="text-lg font-semibold leading-snug">{{ levelLabel(enrollment.program.level) }}</p>
          <p class="break-words text-sm text-app-muted">{{ details }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
          <slot name="end" :enrollment="enrollment" />
          <button v-if="canPrint" type="button" class="app-button gap-2 !px-5" @click="paper?.print()"><AppIcon name="print" class="!size-4" />Print form</button>
        </div>
      </div>
      <div class="mt-4"><slot :enrollment="enrollment" /></div>
      <AppPaper v-if="canPrint" ref="paper"><EnrollmentForm :enrollment="enrollment" :school="enrollment.school" /></AppPaper>
    </template>
    <p v-else class="rounded-lg bg-app-card px-5 py-4 text-app-muted">No enrollment yet. It shows up here after the school approves it.</p>
  </AppLoad>
</template>
