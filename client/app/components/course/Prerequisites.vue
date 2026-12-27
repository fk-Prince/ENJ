<script setup lang="ts">
import type { Course } from '~/api/types';

/** The courses someone has to pass before this one. What was chosen before is listed first. */
type Choice = NonNullable<Course['prerequisites']>[number];
const chosen = defineModel<Choice[]>({ required: true });
const props = defineProps<{ /** This course, it can't come before itself. */ course?: string; error?: string }>();

const { data: courses, error: loadError, refresh } = useAsyncData('every-course', () => loadAll<Course>('/api/courses'), { lazy: true });
const before = chosen.value;
/** Inactive ones only when they were chosen before. */
const all = computed(() => [
  ...before,
  ...(courses.value ?? []).filter(({ uuid, is_active }) => is_active && uuid !== props.course && !before.some((item) => item.uuid === uuid)).map(({ uuid, code, title }) => ({ uuid, code, title })),
]);

const search = ref('');
const shown = computed(() => all.value.filter(({ title, code }) => `${title} ${code}`.toLowerCase().includes(search.value.trim().toLowerCase())));

const isChosen = ({ uuid }: Choice) => chosen.value.some((item) => item.uuid === uuid);
const toggle = (item: Choice) => {
  chosen.value = isChosen(item) ? chosen.value.filter(({ uuid }) => uuid !== item.uuid) : [...chosen.value, item];
};
const problem = useFieldError(() => props.error, () => chosen.value);
const id = useId();
</script>

<template>
  <fieldset class="min-w-0" :aria-describedby="problem ? `${id}-problem` : undefined">
    <legend class="app-label">Prerequisites <span v-if="chosen.length" class="font-normal text-app-muted">{{ chosen.length }} chosen</span></legend>
    <AppLoad :data="courses" :error="loadError" what="courses" @retry="refresh()">
      <template v-if="all.length">
        <AppSearch v-model="search" label="Search prerequisites" placeholder="Search by title or code" class="mt-1.5" @keydown.enter.prevent />
        <div v-if="shown.length" class="mt-2 grid max-h-44 gap-x-6 overflow-y-auto rounded-lg border-[1.5px] px-3.5 py-1.5 sm:grid-cols-2" :class="problem ? 'border-app-danger' : 'border-app-line'">
          <label v-for="(item, index) in shown" :key="item.uuid" class="flex min-h-9 cursor-pointer items-center gap-3 text-[0.8125rem]">
            <input type="checkbox" class="app-check" :checked="isChosen(item)" :aria-invalid="!!problem && !index" @change="toggle(item)" />
            <span class="min-w-0 break-words">{{ item.title }} <span class="text-app-muted">{{ item.code }}</span></span>
          </label>
        </div>
        <p v-else role="status" class="mt-2 text-xs text-app-muted">No courses match.</p>
      </template>
      <p v-else class="mt-1.5 text-xs text-app-muted">No other courses yet.</p>
    </AppLoad>
    <p v-if="problem" :id="`${id}-problem`" class="mt-1.5 text-xs text-app-danger">{{ problem }}</p>
  </fieldset>
</template>
