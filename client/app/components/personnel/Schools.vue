<script setup lang="ts">
import type { User } from '~/api/types';

/** Where someone works. More than one is possible. */
const chosen = defineModel<string[]>({ required: true });
const props = defineProps<{ errors: Record<string, string>; person?: User }>();

const { schools, data, error, load } = useSchools();
/** Schools of this person that the one who is logged in has nothing to do with. */
const elsewhere = computed(() => (data.value ? (props.person?.schools ?? []).filter(({ uuid }) => !schools.value.some((school) => school.uuid === uuid)) : []));
const problem = computed(() => listProblem(props.errors, 'school_uuids'));
const id = useId();
</script>

<template>
  <fieldset :aria-describedby="problem ? `${id}-problem` : undefined" class="min-w-0">
    <legend class="app-label">Schools<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span><span class="sr-only"> (required)</span></legend>
    <AppLoad :data="data" :error="error" what="schools" @retry="load(true)">
      <div v-if="schools.length" class="mt-2 grid gap-x-8 gap-y-1 sm:grid-cols-2 xl:grid-cols-3">
        <!-- The only one there is can't be taken away. -->
        <label v-for="school in schools" :key="school.uuid" class="flex min-h-9 cursor-pointer has-[:disabled]:cursor-default items-center gap-3 text-sm">
          <input v-model="chosen" type="checkbox" :value="school.uuid" class="app-check" :disabled="schools.length === 1 && chosen.includes(school.uuid)" :aria-invalid="!!problem" />
          <span class="min-w-0 break-words">{{ school.name }}<span v-if="school.status === 'inactive'" class="text-app-muted"> (inactive)</span></span>
        </label>
      </div>
      <p v-else class="mt-2 text-sm text-app-muted">No schools yet. An administrator adds them on the Schools page.</p>
    </AppLoad>
    <p v-if="elsewhere.length" class="mt-2 text-sm text-app-muted">Also works at {{ elsewhere.map(({ name }) => name).join(', ') }}</p>
    <p v-if="problem" :id="`${id}-problem`" class="mt-1.5 text-xs text-app-danger">{{ problem }}</p>
  </fieldset>
</template>
