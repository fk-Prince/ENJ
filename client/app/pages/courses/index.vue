<script setup lang="ts">
import type { Course } from '~/api/types';

definePageMeta({ layout: 'app' });
useSeoMeta({ title: 'Courses | ENJ Universal Skills Development Institute' });

const route = useRoute();
const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
const { data, error, refresh, tabs } = useCourses();
const toGrade = user.value?.role === 'teacher' ? useToGrade().data : undefined;

const sections = computed(() => [
  ...tabs.value,
  { id: 'inactive', label: 'Inactive, hidden from students', courses: (data.value ?? []).filter((course) => !course.is_active) },
].filter((section) => section.courses.length));

/** Not set: closed. Null: a new course. */
const editing = ref<Course | null>();
const saved = (title: string) => {
  useToast().success(editing.value ? `Saved ${title}.` : `Added ${title}.`);
  editing.value = undefined;
  void refresh();
};

onMounted(() => {
  if (route.query.new === undefined) return;
  if (isAdmin.value) editing.value = null;
  void navigateTo('/courses', { replace: true });
});
</script>

<template>
  <div>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-4">
      <h1 class="text-2xl font-semibold">Courses</h1>
      <button v-if="isAdmin" type="button" class="pill-primary gap-2 !px-5" @click="editing = null"><AppIcon name="plus" class="!size-4" />Add course</button>
    </div>

    <AppLoad :data="data" :error="error" what="courses" class="mt-6" @retry="refresh()">
      <section v-for="section in sections" :key="section.id" class="mt-7">
        <h2 v-if="sections.length > 1 || section.id === 'inactive'" class="mb-4 text-lg font-semibold">{{ section.label }}</h2>
        <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,17rem),1fr))] gap-5">
          <li v-for="course in section.courses" :key="course.uuid">
            <HomeCourseCard :course="course" :to-grade="toGrade">
              <template v-if="isAdmin" #action>
                <button type="button" class="app-button relative z-10 mt-4 w-full bg-app-card" :aria-label="`Edit ${course.title}`" @click="editing = course">Edit</button>
              </template>
            </HomeCourseCard>
          </li>
        </ul>
      </section>
      <p v-if="!sections.length" class="app-card mt-6 text-app-muted">
        {{ isAdmin ? 'No courses yet. Use Add course to make the first one.' : user?.role === 'teacher' ? 'No courses yet. They show here once an admin gives you a class.' : 'No courses yet. They show here once the school enrolls you.' }}
      </p>
    </AppLoad>

    <CourseForm v-if="editing !== undefined" :course="editing" @close="editing = undefined" @saved="saved" />
  </div>
</template>
