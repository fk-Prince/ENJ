<script setup lang="ts">
defineEmits<{ navigate: [] }>();

const { data, error, refresh, tabs } = useCourses();
const user = useUser();
const active = ref(0);
</script>

<template>
  <div class="w-[30rem] max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-app-line bg-app-card shadow-[0_12px_32px_rgb(8_30_54/0.3)]">
    <div class="flex gap-2 border-b border-app-line px-4 pt-2" role="group" aria-label="Courses to show">
      <button
        v-for="(tab, index) in tabs"
        :key="tab.label"
        type="button"
        class="-mb-px flex min-h-12 items-center gap-2 border-b-[3px] border-transparent px-3 font-medium text-app-muted transition-colors hover:text-app-ink aria-pressed:border-accent-500 aria-pressed:text-app-ink"
        :aria-pressed="index === active"
        @click="active = index"
      >
        {{ tab.label }}
        <span class="tabular-nums opacity-80">{{ tab.courses.length }}</span>
      </button>
    </div>
    <AppLoad :data="data" :error="error" what="your courses" class="px-5" @retry="refresh()">
    <p v-if="!tabs[active]?.courses.length" class="px-5 py-6 text-app-muted">No courses here yet.</p>
    <ul v-else :key="active" class="max-h-[min(30rem,calc(100vh-9rem))] overflow-y-auto p-2">
      <li v-for="course in tabs[active]?.courses" :key="course.uuid">
        <NuxtLink :to="coursePath(course.uuid)" class="flex items-center gap-4 rounded-lg px-3 py-2 hover:bg-app-raised" @click="$emit('navigate')">
          <CourseCover :course="course" class="h-[3.25rem] w-20 shrink-0 rounded-md" />
          <span class="min-w-0">
            <span class="block truncate font-medium">{{ course.title }}</span>
            <span class="block text-sm text-app-muted">{{ (user?.role === 'student' && teacherNames(course.classes)) || course.code }}</span>
          </span>
        </NuxtLink>
      </li>
    </ul>
    </AppLoad>
    <NuxtLink to="/courses" class="flex min-h-14 items-center justify-between border-t border-app-line px-5 font-medium text-app-link hover:bg-app-raised" @click="$emit('navigate')">
      See all courses
      <AppIcon name="right" class="!size-4" />
    </NuxtLink>
  </div>
</template>
