<script setup lang="ts">
import type { Course, Program } from '~/api/types';

/** A program with its courses. */
definePageMeta({ layout: 'admin' });

const { data: program, error, refresh } = useApi<Program>(`/api/programs/${useRoute().params.uuid}`);
useSeoMeta({ title: () => `${program.value?.name ?? 'Program'} | ENJ Universal Skills Development Institute` });

const { stopping, stop, toggle } = useActive<Program>('/api/programs', ({ name }) => name, refresh);
const { stopping: stoppingCourse, stop: stopCourse, toggle: toggleCourse } = useActive<Course>('/api/courses', ({ title }) => title, refresh);

/** Not set: closed. Null: a new course. */
const editing = ref<Course | null>();
const saved = (title: string) => {
  useToast().success(editing.value ? `Saved ${title}.` : `Added ${title}.`);
  editing.value = undefined;
  void refresh();
};
</script>

<template>
  <div>
    <NuxtLink to="/admin/programs" class="-ml-2 inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline"><AppIcon name="left" class="!size-3.5" />Programs</NuxtLink>
    <AppLoad :data="program" :error="error" what="this program" class="mt-2" @retry="refresh()">
      <template v-if="program">
        <header class="app-card mt-1 sm:p-7">
          <div class="flex flex-wrap items-start gap-x-6 gap-y-4">
            <div class="min-w-0 flex-1 basis-72">
              <p class="w-fit max-w-full break-words rounded-lg px-3 py-1.5 text-sm font-semibold" :class="program.is_active ? 'bg-secondary-700 text-white' : 'bg-app-raised text-app-muted'">{{ program.code }}</p>
              <h1 class="mt-3 text-balance break-words text-2xl font-semibold leading-tight">{{ program.name }}</h1>
              <ProgramFacts :program="program" prices class="mt-3" />
            </div>
            <div class="flex flex-wrap gap-2.5">
              <button type="button" class="app-button gap-2 !px-5" @click="toggle(program)"><AppIcon :name="program.is_active ? 'archive' : 'undo'" class="!size-4" />{{ program.is_active ? 'Make inactive' : 'Make active' }}</button>
              <NuxtLink :to="programPath(program.uuid, 'edit')" class="app-button gap-2 !px-5"><AppIcon name="edit" class="!size-4" />Edit</NuxtLink>
            </div>
          </div>
          <p v-if="program.description" class="mt-5 max-w-prose whitespace-pre-line text-pretty break-words leading-relaxed text-app-muted">{{ program.description }}</p>
        </header>

        <section aria-labelledby="courses" class="mt-8">
          <div class="flex min-h-11 flex-wrap items-center justify-between gap-4">
            <h2 id="courses" class="text-lg font-semibold">Courses <span class="font-normal tabular-nums text-app-muted">({{ program.courses?.length ?? 0 }})</span></h2>
            <button v-if="program.is_active" type="button" class="pill-primary gap-2 !px-5" @click="editing = null"><AppIcon name="plus" class="!size-4" />Add course</button>
          </div>
          <ul v-if="program.courses?.length" class="app-card mt-4 divide-y divide-app-line sm:p-6">
            <ProgramCourseRow v-for="course in program.courses" :key="course.uuid" :course="course" :program-id="program.uuid" @edit="editing = course" @toggle="toggleCourse(course)" />
          </ul>
          <p v-else class="app-card mt-4 text-app-muted">{{ program.is_active ? `No courses yet. Use Add course for the first subject of ${program.code}.` : 'No courses. Make this program active to add some.' }}</p>
        </section>
      </template>
    </AppLoad>

    <CourseForm v-if="editing !== undefined" :course="editing" :program-id="program?.uuid" @close="editing = undefined" @saved="saved" />
    <ProgramStop v-if="stopping" :name="stopping.name" :action="stop" @close="stopping = undefined" />
    <AppConfirm v-if="stoppingCourse" title="Make course inactive?" button="Make inactive" safe :action="stopCourse" @close="stoppingCourse = undefined">Students won't see "{{ stoppingCourse.title }}" anymore{{ (stoppingCourse.programs?.length ?? 0) > 1 ? ', in all its programs' : '' }}. Its modules and grades are kept, and you can make it active again at any time.</AppConfirm>
  </div>
</template>
