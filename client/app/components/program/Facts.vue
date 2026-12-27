<script setup lang="ts">
import type { Program } from '~/api/types';

/** The type, the length and the most units of a term, the fees, and whether it is inactive. */
defineProps<{ program: Program; /** Also what the tuition costs. */ prices?: boolean }>();
</script>

<template>
  <ul aria-label="Details" class="flex flex-wrap gap-1.5 text-xs font-medium [&>li]:rounded-md [&>li]:bg-app-raised [&>li]:px-2.5 [&>li]:py-1">
    <li>{{ levelLabel(program.level) }}</li>
    <li>{{ counted(program.years, 'year', 'years') }}</li>
    <li>Up to {{ counted(program.max_units, 'unit', 'units') }} per term</li>
    <li v-if="program.enrollment_fee !== null">{{ program.enrollment_fee ? `${peso(program.enrollment_fee)} enrollment fee` : 'No enrollment fee' }}</li>
    <li v-if="program.miscellaneous_fee">{{ peso(program.miscellaneous_fee) }} miscellaneous</li>
    <template v-if="prices">
      <li v-for="plan in planChoices(program)" :key="plan.value">{{ plan.label }}: {{ plan.detail }}</li>
    </template>
    <li v-if="!program.is_active" class="!bg-accent-400 !text-secondary-900">Inactive</li>
  </ul>
</template>
