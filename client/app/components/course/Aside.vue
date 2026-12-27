<script setup lang="ts">
import type { CourseDetails, CourseView } from '~/api/types';

/** Beside the pages of a course: what was opened, what is due, how the student or class is doing, and who teaches it. */
const props = defineProps<{ course: CourseDetails; views: CourseView[] | null | undefined }>();

const user = useUser();
const isStudent = computed(() => user.value?.role === 'student');
const today = useToday();

// Draws the list again, so "5 seconds ago" doesn't stay there for minutes.
const tick = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => { timer = setInterval(() => tick.value++, 15_000); });
onUnmounted(() => clearInterval(timer));

const total = computed(() => props.course.activities.length);
const done = computed(() => props.course.activities.filter(isDone).length);
const progress = computed(() => (isStudent.value ? percentOf(done.value, total.value) : props.course.class?.progress ?? 0));
const average = computed(() => averageScore(props.course.activities));
const graded = computed(() => props.course.activities.filter((item) => scorePercent(item) !== null).length);
const due = computed(() => props.course.activities
  .filter((item) => item.due_at && schoolDate(item.due_at) >= today.value && !isDone(item))
  .sort((a, b) => a.due_at!.localeCompare(b.due_at!)).slice(0, 3));
</script>

<template>
  <div class="grid items-start gap-4 sm:max-xl:grid-cols-2">
    <section class="app-card">
      <h2 class="flex items-center gap-2.5 font-semibold"><AppIcon name="pulse" class="text-app-link" />Activity</h2>
      <p v-if="views === null" class="mt-2 text-sm text-app-muted">We can't show this right now. Reload the page to try again.</p>
      <div v-else-if="!views" role="status" aria-label="Loading activity" class="mt-4 space-y-4"><span v-for="line in 3" :key="line" class="block h-8 rounded bg-app-raised motion-safe:animate-pulse" /></div>
      <ul v-else :key="tick" class="mt-2 divide-y divide-app-line text-sm">
        <li v-for="(view, index) in views" :key="index" class="py-2.5">
          <p class="flex justify-between gap-3"><span class="font-medium">Anonymous</span><span class="shrink-0 text-xs leading-5 text-app-muted">{{ timeAgo(view.viewed_at) }}</span></p>
          <p class="truncate text-app-muted">Viewed <NuxtLink v-if="view.activity" :to="courseLink(course, view.activity.uuid)" class="underline-offset-4 hover:underline">{{ sectionTitle(course, view.activity) }}</NuxtLink><template v-else>the modules</template></p>
        </li>
      </ul>
    </section>
    <section class="app-card">
      <h2 class="flex items-center gap-2.5 font-semibold"><AppIcon name="clock" class="text-app-link" />Due next</h2>
      <ul v-if="due.length" class="mt-2 divide-y divide-app-line text-sm">
        <li v-for="item in due" :key="item.uuid"><NuxtLink :to="courseLink(course, item.uuid)" class="block py-2.5 underline-offset-4 hover:underline"><span class="block break-words font-medium">{{ sectionTitle(course, item) }}</span><span class="text-app-muted">{{ relativeDay(schoolDate(item.due_at!), today) }}, {{ schoolTime(item.due_at!) }}</span></NuxtLink></li>
      </ul>
      <p v-else class="mt-2 text-sm text-app-muted">Nothing is due.</p>
    </section>
    <section class="app-card grid justify-items-center text-center">
      <h2 class="mb-3 font-semibold">{{ isStudent ? 'Progress' : 'Class progress' }}</h2>
      <AppRing :percent="progress" :label="isStudent ? `${done} of ${total} sections done` : `The class did ${progress}% of the sections`" />
      <p v-if="isStudent" class="mt-2 text-xs text-app-muted">{{ done }} of {{ total }}</p>
    </section>
    <section class="app-card">
      <div class="flex justify-around gap-4 text-center">
        <div><h2 class="mb-3 font-semibold">Grade</h2><AppRing :percent="average === null ? 0 : gradeFill(average)" :label="average === null ? 'No grade yet' : `Grade ${gradeText(average)}`">{{ gradeText(average) || 'None' }}</AppRing></div>
        <div><h2 class="mb-3 font-semibold">Scores</h2><AppRing :percent="average ?? 0" :label="average === null ? 'No scores yet' : `Average score ${Math.round(average)}%`">{{ average === null ? 'None' : `${Math.round(average)}%` }}</AppRing></div>
      </div>
      <p class="mt-3 text-center text-xs text-app-muted">{{ graded ? `${isStudent ? 'From' : 'Average of the class, from'} ${graded} graded ${graded === 1 ? 'assignment' : 'assignments'}` : 'Shows after the first assignment is graded.' }}</p>
    </section>
    <section class="app-card">
      <h2 class="flex items-center gap-2.5 font-semibold"><AppIcon name="teacher" class="text-app-link" />About</h2>
      <dl class="mt-2 divide-y divide-app-line text-sm">
        <div v-if="course.class?.teacher" class="flex items-center justify-between gap-3 py-2"><dt class="text-app-muted">Teacher</dt><dd class="text-right font-medium"><NuxtLink :to="userPath(course.class.teacher.uuid)" class="-my-2 inline-block py-2 text-app-link underline-offset-4 hover:underline">{{ course.class.teacher.name }}</NuxtLink></dd></div>
        <div v-if="course.class" class="flex justify-between gap-3 py-2"><dt class="shrink-0 text-app-muted">Class code</dt><dd class="min-w-0 break-words text-right font-medium">{{ course.class.code }}</dd></div>
        <div v-if="course.class" class="flex justify-between gap-3 py-2"><dt class="shrink-0 text-app-muted">Term</dt><dd class="min-w-0 break-words text-right font-medium">{{ course.class.term.name }}</dd></div>
        <div v-if="course.class?.schedules?.length" class="flex justify-between gap-3 py-2"><dt class="shrink-0 text-app-muted">Schedule</dt><dd class="min-w-0 break-words text-right font-medium">{{ scheduleText(course.class.schedules) }}</dd></div>
        <div class="flex justify-between gap-3 py-2"><dt class="shrink-0 text-app-muted">Course code</dt><dd class="min-w-0 break-words text-right font-medium">{{ course.code }}</dd></div>
        <div v-if="course.enrolled_at" class="flex justify-between gap-3 py-2"><dt class="text-app-muted">Enrolled</dt><dd class="text-right font-medium">{{ longDate(course.enrolled_at) }}</dd></div>
        <div v-if="!isStudent && course.class" class="flex justify-between gap-3 py-2"><dt class="text-app-muted">Students</dt><dd class="font-medium tabular-nums">{{ course.class.students_count }}</dd></div>
      </dl>
    </section>
  </div>
</template>
