<script setup lang="ts">
definePageMeta({ layout: 'app' });
const user = useUser();
/** What is due and the to-do list are for people with classes, so the office and cashiers don't have them. */
const hasSide = computed(() => !isDeskRole(user.value?.role));
/** "College, year 1 at ENJ - Davao City" */
const place = computed(() => {
  const me = user.value;
  if (!me || (me.role !== 'student' && me.role !== 'teacher')) return '';
  const school = me.role === 'student' ? me.school?.name : branchesLabel(me);
  return school ? `${me.detail} at ${school}` : me.detail;
});
useSeoMeta({ title: 'Home | ENJ Universal Skills Development Institute' });
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-5" :class="hasSide ? 'xl:grid-cols-[minmax(0,1fr)_19rem]' : ''">
    <div class="min-w-0 space-y-8">
      <div>
        <h1 class="text-2xl font-semibold">Welcome back, {{ user?.first_name }}</h1>
        <p v-if="place" class="mt-1 text-app-muted">{{ place }}</p>
      </div>
      <template v-if="!hasPlainUi(user?.role)">
        <HomeKpis v-if="user?.role === 'school_admin'" />
        <HomeFeatured />
        <HomeToGrade v-if="user?.role === 'teacher'" />
        <HomeCourses v-if="hasCourses(user?.role)" />
        <HomeWidgets />
      </template>
    </div>
    <div v-if="hasSide" class="grid min-w-0 grid-cols-[minmax(0,1fr)] items-start gap-5 md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)]">
      <HomeSchedule />
      <HomeTodo />
    </div>
  </div>
</template>
