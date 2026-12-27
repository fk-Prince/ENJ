<script setup lang="ts">
import type { Course, Program } from '~/api/types';

const props = defineProps<{ course: Course | null; /** The program a new course is added to. */ programId?: string }>();
const emit = defineEmits<{ close: []; saved: [title: string] }>();

const course = props.course;
const form = reactive({
  title: course?.title ?? '',
  code: course?.code ?? '',
  units: course?.units ?? 3,
  description: course?.description ?? '',
  is_active: course?.is_active ?? true,
  programs: course ? (course.programs ?? []).map(({ uuid }) => uuid) : props.programId ? [props.programId] : [],
});
const { data: programs, error: programsError, refresh: loadPrograms } = useApi<Program[]>('/api/programs');
/** Inactive ones only when the course is in them already. */
const before = [...form.programs];
const choices = computed(() => (programs.value ?? []).filter(({ uuid, is_active }) => is_active || before.includes(uuid)));
const id = useId();
const prerequisites = ref(course?.prerequisites ?? []);
const prerequisiteIds = computed(() => prerequisites.value.map(({ uuid }) => uuid));
const idsBefore = prerequisiteIds.value.join();
const cover = ref<File>();
const { saving, message, errors, submit } = useForm();
const programsProblem = useFieldError(() => Object.entries(errors.value).find(([field]) => /^programs\b/.test(field))?.[1], () => form.programs.length);

const save = async () => {
  const data = {
    ...form,
    // Together with a picture an empty list would not be sent at all, so then it is null.
    ...(prerequisiteIds.value.join() !== idsBefore ? { prerequisite_uuids: prerequisiteIds.value.length || !cover.value ? prerequisiteIds.value : null } : {}),
    ...(cover.value ? { cover: cover.value } : {}),
  };
  const done = await submit(() => apiRequest(course ? `/api/courses/${course.uuid}` : '/api/courses', course ? 'PUT' : 'POST', data));
  if (done) emit('saved', form.title);
};
</script>

<template>
  <AppForm :title="course ? 'Edit course' : 'Add course'" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <AppInput v-model="form.title" label="Course title" required :maxlength="150" :error="errors.title" class="sm:col-span-full" />
    <AppInput v-model="form.code" label="Course code" required :maxlength="30" placeholder="CSS-NC2" :error="errors.code" />
    <AppInput v-model="form.units" label="Units" required type="number" min="0.5" max="9.5" step="0.5" :error="errors.units" />
    <fieldset class="sm:col-span-full" :aria-describedby="programsProblem ? `${id}-programs` : undefined">
      <legend class="app-label">Programs<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span></legend>
      <AppLoad :data="programs" :error="programsError" what="programs" @retry="loadPrograms()">
        <div v-if="choices.length" class="mt-1.5 grid max-h-44 gap-x-6 overflow-y-auto rounded-lg border-[1.5px] px-3.5 py-1.5 sm:grid-cols-2" :class="programsProblem ? 'border-app-danger' : 'border-app-line'">
          <label v-for="(program, index) in choices" :key="program.uuid" class="flex min-h-9 cursor-pointer items-center gap-3 text-[0.8125rem]">
            <input v-model="form.programs" type="checkbox" :value="program.uuid" class="app-check" :aria-invalid="!!programsProblem && !index" />
            <span class="min-w-0 break-words">{{ program.name }}</span>
          </label>
        </div>
        <p v-else class="mt-1.5 text-xs text-app-muted">No active programs yet. An administrator adds them on the Programs page.</p>
      </AppLoad>
      <p v-if="programsProblem" :id="`${id}-programs`" class="mt-1.5 text-xs text-app-danger">{{ programsProblem }}</p>
    </fieldset>
    <CoursePrerequisites v-model="prerequisites" :course="course?.uuid" :error="listProblem(errors, 'prerequisite_uuids')" class="sm:col-span-full" />
    <AppInput v-model="form.description" label="Description" :rows="5" :maxlength="5000" :error="errors.description" class="sm:col-span-full" />
    <AppImageInput v-model="cover" label="Picture" :current="course?.cover_url" :width="960" :height="640" :error="errors.cover" class="sm:col-span-full" />
    <AppSwitch v-if="course" v-model="form.is_active" label="Active" hint="Turn this off to hide the course from students. Modules and grades are kept." class="sm:col-span-full" />
  </AppForm>
</template>
