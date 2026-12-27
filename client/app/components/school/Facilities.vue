<script setup lang="ts">
const form = defineModel<SchoolFormData>('form', { required: true });
defineProps<{ errors: Record<string, string> }>();

const BUILDINGS = [{ value: '' as const, label: 'Not chosen' }, { value: 'owned' as const, label: 'Owned' }, { value: 'leased' as const, label: 'Leased' }];
</script>

<template>
  <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
    <AppInput v-model="form.floors_count" label="Floors" type="number" min="1" :error="errors.floors_count" />
    <AppInput v-model="form.floor_area" label="Size in square meters" type="number" min="1" step="any" :error="errors.floor_area" />
    <AppInput v-model="form.rooms_count" label="Classrooms" type="number" min="1" :error="errors.rooms_count" />
    <AppInput v-model="form.capacity" label="Maximum students" type="number" min="1" :error="errors.capacity" />
    <AppCombobox v-model="form.building" label="Building" :items="BUILDINGS" :error="errors.building" />
    <AppInput v-if="form.building === 'leased'" v-model="form.lease_ends_on" label="Lease ends on" type="date" :error="errors.lease_ends_on" />
  </div>
</template>
