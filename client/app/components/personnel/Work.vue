<script setup lang="ts">
import type { Program, User } from '~/api/types';

const form = defineModel<PersonnelFormData>('form', { required: true });
const props = defineProps<{ errors: Record<string, string>; person?: User }>();

const { data: allPrograms, error: programsError, refresh } = useApi<Program[]>('/api/programs');
/** What they had stays in the list after it is unticked, also when it isn't offered anymore. */
const programs = computed(() => (allPrograms.value ?? []).filter(({ uuid, is_active }) => is_active || props.person?.programs?.some((program) => program.uuid === uuid)));

const EMPLOYMENT = [{ value: '' as const, label: 'Not chosen' }, ...EMPLOYMENT_TYPES];
const programProblem = computed(() => listProblem(props.errors, 'program_uuids'));
const today = useToday();
const id = useId();
</script>

<template>
  <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
    <AppCombobox v-if="form.role === 'teacher'" v-model="form.employment_type" label="Employment type" :items="EMPLOYMENT" :error="errors.employment_type" />
    <AppInput v-else v-model="form.position" label="Job title" :maxlength="100" autocomplete="off" placeholder="Branch manager" :error="errors.position" />
    <AppInput v-model="form.hired_on" label="Date hired" type="date" min="1950-01-02" :max="addDays(today, 365)" :error="errors.hired_on" />

    <fieldset v-if="form.role === 'teacher'" :aria-describedby="programProblem ? `${id}-programs` : undefined" class="min-w-0 sm:col-span-full">
      <legend class="app-label">Programs they teach</legend>
      <AppLoad :data="allPrograms" :error="programsError" what="programs" @retry="refresh()">
        <div v-if="programs.length" class="mt-2 grid gap-x-8 gap-y-1 sm:grid-cols-2 xl:grid-cols-3">
          <label v-for="program in programs" :key="program.uuid" class="flex min-h-9 cursor-pointer items-center gap-3 text-sm">
            <input v-model="form.program_uuids" type="checkbox" :value="program.uuid" class="app-check" :aria-invalid="!!programProblem" />
            <span class="min-w-0 break-words">{{ program.name }}<span v-if="!program.is_active" class="text-app-muted"> (not offered anymore)</span></span>
          </label>
        </div>
        <p v-else class="mt-2 text-sm text-app-muted">No programs yet. An administrator adds them on the Programs page.</p>
      </AppLoad>
      <p v-if="programProblem" :id="`${id}-programs`" class="mt-1.5 text-xs text-app-danger">{{ programProblem }}</p>
    </fieldset>
  </div>
</template>
