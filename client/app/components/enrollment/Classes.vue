<script setup lang="ts">
import type { ClassRow, EnrollStudent, Term } from '~/api/types';

/** Right on the Enrollment page: the classes of the term to put the students in. */
const props = defineProps<{ term: Term; school: string; students: EnrollStudent[] }>();
const chosen = defineModel<ClassRow[]>({ required: true });

const user = useUser();
const search = ref('');
const { data, error, isLoading, refresh, loadMore } = usePagedList<ClassRow>('/api/classes', () => ({ term: props.term.uuid, school: props.school, search: search.value.trim() }));

/** Every class of the term and school, to know about the others of a course. The list can show only some. Undefined until that is needed. */
const everyClass = shallowRef<ClassRow[]>();
let latestLoad = 0;
watch(data, async (page) => {
  if (!page || !props.term.is_open) return;
  if (!search.value.trim() && page.data.length >= page.meta.total) {
    latestLoad++;
    everyClass.value = page.data;
    return;
  }
  if (everyClass.value || !page.data.some(isClassFull)) return;
  const mine = ++latestLoad;
  try {
    const all = await loadAll<ClassRow>('/api/classes', { term: props.term.uuid, school: props.school || undefined });
    if (mine === latestLoad) everyClass.value = all;
  } catch {
    // Without it nothing is blocked here. The server checks it too.
  }
});
defineExpose({
  refresh: () => {
    latestLoad++;
    everyClass.value = undefined;
    return refresh();
  },
});
const shown = computed(() => data.value && { ...data.value, data: fullClassesLast(data.value.data) });
const ofCourse = (item: ClassRow) => everyClass.value?.filter(({ course }) => course.uuid === item.course.uuid) ?? [];
/** Someone who is in the course already only moves, so they need no new place. */
const blocked = (item: ClassRow) => {
  if (!isCourseFull(ofCourse(item))) return '';
  const isMove = props.students.length > 0 && props.students.every(({ classes }) => classes.some(({ course }) => course.uuid === item.course.uuid));
  return isMove ? '' : `Every class of ${item.course.title} is full. Add a class or raise a maximum first.`;
};
const note = (item: ClassRow) => (chosen.value.some(({ uuid }) => uuid === item.uuid) ? otherPlaces('Class', item, fullClassesLast(ofCourse(item)), placesLeft) : '');
const spoken = computed(() => chosen.value.map(note).filter(Boolean).join(' '));

/** A student is in one class of a course, so a second one takes the place of the first. */
const choose = (list: ClassRow[]) => {
  chosen.value = list.filter((item, index) => !list.slice(index + 1).some((later) => later.course.uuid === item.course.uuid));
};
</script>

<template>
  <section aria-labelledby="enroll-classes" class="overflow-hidden rounded-xl bg-app-card">
    <div class="space-y-4 p-4 sm:p-5">
      <h2 id="enroll-classes" class="text-lg font-semibold">Classes</h2>
      <AppSearch v-model="search" label="Find a class" placeholder="Search by class code, course or teacher" />
      <p v-if="term.is_open" class="text-pretty text-sm text-app-muted">You can choose one class of each course. A second one replaces the first.</p>
    </div>

    <EnrollmentList :model-value="chosen" :data="shown" :error="error" :loading="isLoading" :read-only="!term.is_open" :blocked="blocked" what="classes" @update:model-value="choose" @retry="refresh" @more="loadMore">
      <template #default="{ item }">
        <span class="flex items-baseline justify-between gap-4"><span class="min-w-0 break-words font-medium">{{ className(item.course, item.code) }}</span><CourseFullBadge v-if="isClassFull(item) || isCourseFull(ofCourse(item))" /><span v-else class="shrink-0 text-sm tabular-nums text-app-muted">{{ term.is_open && item.max_students ? placesText(placesLeft(item)!) : classSize(item) }}</span></span>
        <span class="block break-words text-sm text-app-muted">{{ item.teacher?.name ?? 'No teacher yet' }}</span>
        <span class="block break-words text-sm text-app-muted">{{ item.schedules?.length || !term.is_open ? scheduleText(item.schedules) : 'A free time and room is chosen when you put someone in it' }}</span>
      </template>
      <template #extra="{ item }"><p v-if="note(item)" class="-mt-1 text-pretty px-4 pb-3 pl-11 text-sm sm:px-5 sm:pl-12">{{ note(item) }}</p></template>
      <template #empty>
        <template v-if="search.trim()">No classes match. Try part of a class code, course or teacher.</template>
        <template v-else>{{ term.name }} has no classes yet. <NuxtLink v-if="isAdminRole(user?.role)" to="/admin/classes" class="font-medium text-app-link underline underline-offset-4">Add a class</NuxtLink><template v-else>An admin adds them.</template></template>
      </template>
    </EnrollmentList>
    <p role="status" class="sr-only">{{ spoken }}</p>
  </section>
</template>
