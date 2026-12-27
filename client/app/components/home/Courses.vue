<script setup lang="ts">
const user = useUser();
const { data, error, refresh, tabs } = useCourses();
const toGrade = user.value?.role === 'teacher' ? useToGrade().data : undefined;

const route = useRoute();
const query = computed(() => String(route.query.q ?? '').trim());
const active = ref(0);
const current = computed({
  get: () => tabs.value[active.value]?.id ?? '',
  set: (id: string) => {
    active.value = tabs.value.findIndex((tab) => tab.id === id);
  },
});

const filtered = computed(() =>
  tabs.value.map((tab) => tab.courses.filter((course) =>
    `${course.title} ${teacherNames(course.classes)} ${course.classes.map((item) => item.code).join(' ')}`.toLowerCase().includes(query.value.toLowerCase()),
  )),
);
const courses = computed(() => filtered.value[active.value] ?? []);

// When a search only matches the other tab, show that tab.
watch([query, data], () => {
  if (courses.value.length) return;
  const match = filtered.value.findIndex((list) => list.length);
  if (match >= 0) active.value = match;
}, { immediate: true });

const { slider, atStart, atEnd, measure, slide, stop } = useSlider();
// Another tab or search starts from the first course.
watch(courses, () => {
  stop();
  slider.value?.scrollTo({ left: 0 });
  measure();
}, { flush: 'post' });
</script>

<template>
  <section id="courses" aria-labelledby="courses-title" class="relative scroll-mt-6">
    <h2 id="courses-title" class="text-lg font-semibold">Courses</h2>

    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-3">
      <AppPillTabs v-model="current" :tabs="tabs.map((tab, index) => ({ id: tab.id, label: tab.label, count: filtered[index]?.length }))" label="Courses" panel="course-list" />
      <p v-if="query" class="text-sm text-app-muted">
        Results for "{{ query }}"
        <NuxtLink to="/home" class="ml-2 inline-block py-2 font-medium text-app-link underline underline-offset-4">Clear search</NuxtLink>
      </p>
      <div v-if="courses.length" v-show="!(atStart && atEnd)" class="ml-auto flex gap-2 max-sm:absolute max-sm:-top-2 max-sm:right-0">
        <button type="button" class="app-icon-button bg-app-card aria-disabled:cursor-default aria-disabled:opacity-40" aria-label="Previous course" aria-controls="course-list" :aria-disabled="atStart" @click="slide(-1)">
          <AppIcon name="left" />
        </button>
        <button type="button" class="app-icon-button bg-app-card aria-disabled:cursor-default aria-disabled:opacity-40" aria-label="Next course" aria-controls="course-list" :aria-disabled="atEnd" @click="slide(1)">
          <AppIcon name="right" />
        </button>
      </div>
    </div>

    <div id="course-list" role="tabpanel" :aria-labelledby="`tab-${tabs[active]?.id}`" class="mt-5">
      <AppLoad :data="data" :error="error" what="courses" @retry="refresh()">
      <ul
        v-if="courses.length"
        ref="slider"
        class="flex snap-x snap-mandatory gap-5 overflow-x-auto overscroll-x-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
        @scroll.passive="measure"
      >
        <li v-for="course in courses" :key="course.uuid" class="w-[85%] shrink-0 snap-start sm:w-[calc((100%-1.25rem)/2)] min-[1440px]:w-[calc((100%-2.5rem)/3)] min-[1700px]:w-[calc((100%-3.75rem)/4)]"><HomeCourseCard :course="course" :to-grade="toGrade" /></li>
      </ul>
      <p v-else class="app-card text-app-muted">
        {{ query ? 'No courses match your search. Try a shorter word or a teacher\'s name.' : 'No courses here yet.' }}
        <NuxtLink v-if="!query && isAdminRole(user?.role)" to="/courses?new=1" class="ml-1 font-medium text-app-link underline underline-offset-4">Add the first course</NuxtLink>
      </p>
      </AppLoad>
    </div>
  </section>
</template>
