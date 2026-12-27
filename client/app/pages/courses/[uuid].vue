<script setup lang="ts">
import type { Activity, ActivityType, CourseClass, CourseDetails, CourseView, Lesson } from '~/api/types';
import type { NavTab } from '~/utils/appNav';

definePageMeta({ layout: 'app' });

const route = useRoute();
const user = useUser();

// Admins add modules and classes. Teachers of the course and admins fill the modules, and give the sections to their class.
const isAdmin = computed(() => isAdminRole(user.value?.role));
const canManage = computed(() => isAdmin.value || user.value?.role === 'teacher');

/** The class someone looks at (?class=id). Students only choose when they took the course in several terms. */
const classId = computed(() => String(route.query.class ?? ''));
const url = `/api/courses/${route.params.uuid}`;
const { data: course, error, refresh } = useAsyncData(url, () => loadData<CourseDetails>(url, classId.value ? { class: classId.value } : {}), { lazy: true, watch: [classId] });

/** The section in the address (?open=id), instead of a tab. */
const openId = computed(() => String(route.query.open ?? ''));
/** Teachers and admins first see the course itself: its classes, and the modules that all classes share. */
const isShared = computed(() => canManage.value && !classId.value && (!openId.value || route.query.tab === 'modules' || course.value?.class === null));
/** Undefined when it was removed or isn't theirs, then students see their newest one. A link to a section without a class shows the first class. */
const currentClass = computed(() => {
  const chosen = course.value?.classes.find((item) => isSameId(item.uuid, classId.value));
  return chosen ?? (classId.value && canManage.value ? undefined : course.value?.class);
});
/** After choosing another class, until its own dates and results are here. */
const isLoadingClass = computed(() => !isShared.value && !!currentClass.value && currentClass.value.uuid !== course.value?.class?.uuid);
const shown = computed<CourseDetails | null | undefined>(() => course.value && (isShared.value
  ? { ...course.value, class: null, kept: { tab: 'modules' }, activities: course.value.activities.map((item) => ({ ...item, given_at: null, due_at: null })) }
  : { ...course.value, kept: canManage.value || classId.value ? { class: shortId(currentClass.value?.uuid) } : {} }));
const opened = computed(() => shown.value?.activities.find((item) => isSameId(item.uuid, openId.value)));

const tabs = computed<NavTab[]>(() => (isShared.value
  ? [{ id: 'classes', label: 'Classes', icon: 'users' }, { id: 'modules', label: 'Modules', icon: 'book' }]
  : [
      { id: 'modules', label: 'Modules', icon: 'book' },
      { id: 'assignments', label: 'Assignments', icon: 'clipboard' },
      { id: 'calendar', label: 'Calendar', icon: 'calendar' },
      ...(canManage.value ? [{ id: 'students', label: 'Students', icon: 'users' as const }, { id: 'grades', label: 'Grades', icon: 'star' as const }, { id: 'seats', label: 'Seat plan', icon: 'grid' as const }] : []),
    ]));
const tab = useTab(tabs);
/** Without the panel on the right, so the plan of a room and the grades have more space. */
const isWide = computed(() => !opened.value && (isShared.value || ['seats', 'grades'].includes(tab.value.id)));
const myTerms = computed(() => (canManage.value ? [] : course.value?.classes ?? []).map((item) => ({ value: item.uuid, label: item.term.name, detail: `Class ${item.code}` })));
const openTerm = (uuid: string) => navigateTo({ query: { ...route.query, class: shortId(uuid) } });
useSeoMeta({ title: () => `${course.value?.title ?? 'Course'} | ENJ Universal Skills Development Institute` });

/** What people opened last. Undefined while it loads, null when that failed. */
const views = ref<CourseView[] | null>();
// Tells the API what is open now, for the Activity panel and the "opened" mark in the list of sections.
watch([() => (isShared.value || isLoadingClass.value || (canManage.value && !currentClass.value) ? undefined : openId.value ? opened.value?.uuid : course.value && ''), () => currentClass.value?.uuid], async ([section, inClass], [, before]) => {
  if (inClass !== before) views.value = undefined;
  if (import.meta.server || section === undefined || section === null) return;
  const isNew = user.value?.role === 'student' && opened.value && !opened.value.is_opened;
  try {
    views.value = (await apiRequest<{ data: CourseView[] }>(`/api/courses/${course.value!.uuid}/views`, 'POST', { activity_uuid: section || null, class_uuid: inClass ?? null })).data;
    // Not together with a request that started before this one was saved.
    if (isNew) await refresh({ dedupe: 'cancel' });
  } catch {
    views.value ??= null;
  }
}, { immediate: true });

/** Not set: closed. Null: a new one. */
const editingModule = ref<Lesson | null>();
const editingItem = ref<{ item: Activity | null; module?: string; type?: ActivityType }>();
const editingClass = ref<CourseClass | null>();
const removing = ref<{ url: string; title: string; text: string }>();

const reload = async (text?: string) => {
  if (text) useToast().success(text);
  editingModule.value = undefined;
  editingItem.value = undefined;
  editingClass.value = undefined;
  // The course cards show the progress too.
  await Promise.all([refresh(), refreshNuxtData('/api/courses')]);
};
const askModule = (item: Lesson) => {
  const count = course.value?.activities.filter((one) => one.lesson_uuid === item.uuid).length ?? 0;
  removing.value = { url: `/api/lessons/${item.uuid}`, title: 'Remove module?', text: `"${item.title}"${count ? ` and its ${count === 1 ? 'section' : `${count} sections`}, with everything students of all classes submitted and their grades,` : ''} will be gone. You can't undo this.` };
};
const askItem = (item: Activity) => {
  removing.value = { url: `/api/activities/${item.uuid}`, title: 'Remove section?', text: `"${item.title}"${hasScore(item) ? ' and everything students of all classes submitted for it, with the grades,' : ''} will be gone. You can't undo this.` };
};
const askClass = (item: CourseClass) => {
  removing.value = { url: `/api/classes/${item.uuid}`, title: 'Remove class?', text: removeClassText(className(course.value, item.code)) };
};
const remove = async () => {
  await apiRequest(removing.value!.url, 'DELETE');
  if (opened.value) await navigateTo(courseLink(shown.value!));
  await reload();
};
</script>

<template>
  <div>
    <NuxtLink :to="canManage && !isShared ? coursePath(String(route.params.uuid)) : '/courses'" class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-app-link"><AppIcon name="left" class="!size-4" />{{ canManage && !isShared ? 'All classes' : 'All courses' }}</NuxtLink>
    <AppLoad :data="course" :error="error" what="this course" @retry="refresh()">
      <template v-if="course && shown">
        <h1 class="text-balance break-words text-2xl font-semibold">{{ course.title }}<template v-if="!isShared && currentClass"> - {{ currentClass.code }}</template><span v-if="!course.is_active" class="ml-3 rounded-full bg-app-raised px-3 py-1 align-middle text-xs font-medium text-app-muted">Inactive</span></h1>
        <p v-if="isShared && !openId" class="mt-1 break-words text-app-muted">{{ course.code }}</p>
        <p v-else-if="canManage && currentClass" class="mt-1 text-app-muted">{{ currentClass.term.name }}<span v-if="!currentClass.term.is_open" class="ml-3 rounded-full bg-app-raised px-2.5 py-0.5 text-xs font-medium">Closed</span></p>
        <AppText v-if="course.description && !openId && (isShared || !canManage)" :text="course.description" class="mt-2 max-w-[75ch] text-app-muted" />
        <AppCombobox v-if="myTerms.length > 1 && !openId" :model-value="currentClass?.uuid ?? ''" label="Term" placeholder="Choose a term" :items="myTerms" class="mt-4 w-full sm:w-80" @update:model-value="openTerm" />
        <p v-if="onlyLooking(course.class) && !isLoadingClass" class="mt-4 flex items-start gap-3 text-sm text-app-muted"><AppIcon name="lock" class="mt-px !size-[1.125rem]" />{{ onlyLooking(course.class) }}</p>

        <p v-if="canManage && !isShared && !currentClass" class="app-card mt-5 text-app-muted">This class was removed, or you don't have access to it. <NuxtLink :to="coursePath(course.uuid)" class="font-medium text-app-link underline underline-offset-4">See the classes of this course</NuxtLink></p>
        <p v-else-if="isLoadingClass" role="status" class="mt-5 flex items-center gap-3 py-4 text-sm text-app-muted"><span class="size-4 animate-spin rounded-full border-2 border-app-line border-t-app-link motion-reduce:animate-none" aria-hidden="true" />Loading this class…</p>
        <div v-else class="mt-5 grid items-start gap-5" :class="isWide ? '2xl:grid-cols-[13rem_minmax(0,1fr)]' : 'xl:grid-cols-[minmax(0,1fr)_17rem] 2xl:grid-cols-[13rem_minmax(0,1fr)_18rem]'">
          <CourseMenu :tabs="tabs" :current="openId ? '' : tab.id" :query="isShared ? {} : shown.kept ?? {}" class="min-w-0 xl:col-span-full 2xl:sticky 2xl:top-4 2xl:col-span-1" />

          <div class="min-w-0">
            <CourseSection v-if="opened" :key="opened.uuid" :item="opened" :course="shown" :can-manage="canManage" @changed="reload" @edit="editingItem = { item: $event }" @remove="askItem" />
            <p v-else-if="openId" class="app-card text-app-muted">This section was removed. <NuxtLink :to="courseLink(shown)" class="font-medium text-app-link underline underline-offset-4">Back to the modules</NuxtLink></p>
            <CourseClassList v-else-if="tab.id === 'classes'" :course="course.uuid" :classes="course.classes" :is-admin="isAdmin" @add="editingClass = null" @edit="editingClass = $event" @remove="askClass" />
            <CourseModules v-else-if="tab.id === 'modules'" :course="shown" :can-manage="canManage" :is-admin="isAdmin" @add="editingItem = { item: null, module: $event }" @edit="editingModule = $event" @remove="askModule" />
            <CourseAssignments v-else-if="tab.id === 'assignments'" :course="shown" :can-manage="canManage" @add="editingItem = { item: null, type: 'activity' }" />
            <CourseCalendar v-else-if="tab.id === 'calendar'" :course="shown" />
            <RoomSeats v-else-if="tab.id === 'seats' && currentClass" :key="`seats-${currentClass.uuid}`" :item="currentClass" />
            <CourseGrades v-else-if="tab.id === 'grades' && currentClass" :key="`grades-${currentClass.uuid}`" :item="currentClass" />
            <CourseStudents v-else-if="currentClass" :key="currentClass.uuid" :item="currentClass" @changed="reload()" />
          </div>

          <CourseSectionAside v-if="opened" :item="opened" :in-class="shown.class?.uuid" :read-only="!!onlyLooking(shown.class)" @changed="reload" />
          <CourseAside v-else-if="!isWide" :course="shown" :views="views" />
        </div>

        <CourseModuleForm v-if="editingModule !== undefined" :course="course.uuid" :module="editingModule" @close="editingModule = undefined" @saved="reload(`Saved ${$event}.`)" />
        <CourseActivityForm v-if="editingItem" :course="shown" :activity="editingItem.item" :module="editingItem.module" :type="editingItem.type" @close="editingItem = undefined" @saved="reload(`Saved ${$event}.`)" />
        <CourseClassForm v-if="editingClass !== undefined" :course="course.uuid" :item="editingClass" @close="editingClass = undefined" @saved="reload(`Saved class ${$event.code}.`)" />
        <AppConfirm v-if="removing" :title="removing.title" button="Remove" :action="remove" @close="removing = undefined">{{ removing.text }}</AppConfirm>
      </template>
    </AppLoad>
  </div>
</template>
