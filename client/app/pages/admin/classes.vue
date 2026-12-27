<script setup lang="ts">
import type { ClassRow, CourseClass } from '~/api/types';

definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Classes | ENJ Universal Skills Development Institute' });

const route = useRoute();
const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
const { terms, data: termData, error: termError, currentTerm } = useTerms();
const { schools, hasMany } = useSchools();

/** Not chosen yet: the newest open term. */
const chosenTerm = ref<string>();
const termId = computed({
  get: () => chosenTerm.value ?? currentTerm.value?.uuid ?? '',
  set: (uuid) => {
    chosenTerm.value = uuid;
  },
});
const form = reactive({ search: '', school: '', withoutTeacher: route.query.without_teacher === '1' });
const termItems = computed(() => [{ value: '', label: 'All terms' }, ...terms.value.map((term) => ({ value: term.uuid, label: term.name, detail: term.is_open ? undefined : 'Closed' }))]);
const schoolItems = computed(() => [{ value: '', label: 'All schools' }, ...schools.value.map((school) => ({ value: school.uuid, label: school.name, detail: school.code }))]);

const { data, error, isLoading, refresh, loadMore } = usePagedList<ClassRow>('/api/classes', () => (termData.value || termError.value
  ? { term: termId.value, school: form.school, search: form.search.trim(), without_teacher: form.withoutTeacher ? '1' : '' }
  : null));
const isFiltered = computed(() => !!(form.search.trim() || form.school || form.withoutTeacher));

/** Not set: closed. Null: a new class. */
const editing = ref<ClassRow | null>();
/** Registrars only change the times and rooms. */
const scheduling = ref<ClassRow>();
const scheduled = (item: CourseClass) => {
  useToast().success(`Saved the schedule of ${className(scheduling.value!.course, item.code)}.`, scheduleText(item.schedules));
  scheduling.value = undefined;
  void refresh();
};
const removing = ref<ClassRow>();
const opened = ref<ClassRow>();
const saved = (item: CourseClass) => {
  // A new one without a schedule got a free time and room.
  useToast().success(editing.value ? `Saved class ${item.code}.` : `Added class ${item.code}.`, scheduleText(item.schedules));
  editing.value = undefined;
  void refresh();
};
const remove = async () => {
  await apiRequest(`/api/classes/${removing.value!.uuid}`, 'DELETE');
  useToast().success(`Deleted ${className(removing.value!.course, removing.value!.code)}.`);
  await refresh();
};
</script>

<template>
  <div>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-4">
      <h1 class="text-2xl font-semibold">Classes</h1>
      <button v-if="isAdmin" type="button" class="pill-primary gap-2 !px-5" @click="editing = null"><AppIcon name="plus" class="!size-4" />Add class</button>
    </div>
    <div class="mt-4 flex flex-wrap items-end gap-x-4 gap-y-3">
      <AppSearch v-model="form.search" label="Find a class" placeholder="Search by class code, course or teacher" class="w-full sm:w-96" />
      <AppCombobox v-model="termId" label="Term" :items="termItems" :search="termItems.length > 8" class="w-full sm:w-60" />
      <AppCombobox v-if="hasMany" v-model="form.school" label="School" :items="schoolItems" :search="schoolItems.length > 8" class="w-full sm:w-60" />
      <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm"><input v-model="form.withoutTeacher" type="checkbox" class="app-check" />Only without a teacher</label>
    </div>

    <AppLoad :data="data" :error="error" what="classes" class="mt-6" @retry="refresh">
      <div v-if="data?.data.length" class="mt-6 rounded-xl bg-app-card p-2 transition-opacity sm:p-5" :class="isLoading ? 'opacity-60' : ''" :aria-busy="isLoading">
        <table class="w-full table-fixed text-left text-[0.9375rem]">
          <caption class="sr-only">Classes</caption>
          <thead class="text-xs">
            <tr class="[&>th]:bg-app-bg [&>th]:py-3 [&>th]:font-semibold">
              <th scope="col" class="rounded-l-lg px-3 max-md:rounded-r-lg sm:px-5">Class</th>
              <th scope="col" class="hidden px-2 md:table-cell">Teacher</th>
              <th v-if="hasMany" scope="col" class="hidden w-28 px-2 xl:table-cell">School</th>
              <th scope="col" class="hidden w-44 px-2 md:table-cell xl:w-60">Students</th>
              <th scope="col" class="hidden w-36 rounded-r-lg md:table-cell"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-app-line">
            <tr v-for="item in data.data" :key="item.uuid">
              <th scope="row" class="px-3 py-3.5 font-medium sm:px-5">
                <NuxtLink v-if="isAdmin" :to="coursePath(item.course.uuid, undefined, item.uuid)" class="break-words underline-offset-4 hover:underline">{{ className(item.course, item.code) }}</NuxtLink>
                <span v-else class="break-words">{{ className(item.course, item.code) }}</span>
                <span class="mt-0.5 block space-y-0.5 break-words text-sm font-normal text-app-muted">
                  <span class="block">{{ scheduleText(item.schedules) }}</span>
                  <span class="block md:hidden">{{ item.teacher?.name ?? 'No teacher yet' }}</span>
                  <span v-if="hasMany" class="block xl:hidden">{{ item.school?.name }}</span>
                  <span v-if="!termId || !item.term.is_open" class="block">{{ item.term.name }}{{ item.term.is_open ? '' : ', closed' }}</span>
                </span>
                <!-- On a phone the buttons go under the name, so long names keep their space. -->
                <div class="mt-2 flex flex-wrap gap-2 font-normal md:hidden">
                  <button type="button" class="app-button" :aria-label="`${classSize(item)}, ${className(item.course, item.code)}`" @click="opened = item">{{ classSize(item) }}</button>
                  <CourseFullBadge v-if="isClassFull(item)" class="self-center" />
                  <AdminRowActions v-if="isAdmin" :name="className(item.course, item.code)" @edit="editing = item" @remove="removing = item" />
                  <button v-else-if="item.term.is_open" type="button" class="app-button gap-2" :aria-label="`Change schedule of ${className(item.course, item.code)}`" @click="scheduling = item"><AppIcon name="clock" class="!size-4" />Schedule</button>
                </div>
              </th>
              <td class="hidden break-words px-2 md:table-cell" :class="item.teacher ? '' : 'text-app-muted'">{{ item.teacher?.name ?? 'No teacher yet' }}</td>
              <td v-if="hasMany" class="hidden break-words px-2 text-app-muted xl:table-cell" :title="item.school?.name">{{ item.school?.code }}</td>
              <td class="hidden px-2 py-2 md:table-cell"><div class="flex flex-wrap items-center gap-2"><button type="button" class="app-button tabular-nums" :aria-label="`${classSize(item)}, ${className(item.course, item.code)}`" @click="opened = item">{{ classSize(item) }}</button><CourseFullBadge v-if="isClassFull(item)" /></div></td>
              <td class="hidden py-2 pr-2 md:table-cell"><AdminRowActions v-if="isAdmin" :name="className(item.course, item.code)" class="justify-end" @edit="editing = item" @remove="removing = item" /><div v-else-if="item.term.is_open" class="text-right"><button type="button" class="app-button gap-2" :aria-label="`Change schedule of ${className(item.course, item.code)}`" @click="scheduling = item"><AppIcon name="clock" class="!size-4" />Schedule</button></div></td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else-if="isFiltered" class="app-card mt-6 text-app-muted">No classes match. Try other words or filters.</p>
      <p v-else-if="termData && !terms.length" class="app-card mt-6 text-app-muted">No classes yet, and no term to put them in. <NuxtLink v-if="isAdmin" to="/admin/terms" class="font-medium text-app-link underline underline-offset-4">Add a term first</NuxtLink><template v-else>An admin adds them.</template></p>
      <p v-else class="app-card mt-6 text-app-muted">{{ termId ? 'No classes in this term yet.' : 'No classes yet.' }} {{ isAdmin ? 'Use Add class to make the first one.' : 'An admin adds them.' }}</p>

      <div v-if="data && data.meta.current_page < data.meta.last_page" class="mt-5 flex flex-wrap items-center gap-4 text-sm text-app-muted">
        <button type="button" class="app-button text-app-ink" :disabled="isLoading" @click="loadMore">Show more</button>{{ data.data.length }} of {{ data.meta.total.toLocaleString('en-US') }}
      </div>
      <p v-if="data && error" role="alert" class="mt-3 text-sm text-app-danger">{{ errorText(error) }}</p>
    </AppLoad>

    <AppDialog v-if="opened" :title="className(opened.course, opened.code)" wide @close="opened = undefined">
      <p class="mb-3 text-sm text-app-muted">{{ opened.term.name }}</p>
      <CourseStudents :item="opened" @changed="refresh" />
      <template #buttons><button type="button" class="app-button !px-6" @click="opened = undefined">Close</button></template>
    </AppDialog>
    <CourseClassForm v-if="editing !== undefined" :item="editing" @close="editing = undefined" @saved="saved" />
    <CourseScheduleForm v-if="scheduling" :item="scheduling" @close="scheduling = undefined" @saved="scheduled" />
    <AppConfirm v-if="removing" title="Delete class?" button="Delete" :action="remove" @close="removing = undefined">{{ removeClassText(className(removing.course, removing.code)) }}</AppConfirm>
  </div>
</template>
