<script setup lang="ts">
import type { EnrollStudent, Group, Term } from '~/api/types';

/** Left on the Enrollment page: find students, tick them, and see or change the classes they have in the term. */
const props = defineProps<{ term: Term; school: string }>();
const emit = defineEmits<{ changed: [] }>();
const chosen = defineModel<EnrollStudent[]>({ required: true });

const query = useRoute().query;
const { data: groups, error: groupError } = useApi<Group[]>('/api/groups');
const form = reactive({ search: '', level: '', year: '', group: '', without: query.without === '1' });
// From a link to one group. Its full id is in the list of groups.
watch(groups, (list) => {
  form.group ||= list?.find((group) => isSameId(group.uuid, String(query.group ?? '')))?.uuid ?? '';
}, { immediate: true });
/** The filter of that link isn't set yet. */
const isWaiting = computed(() => !!query.group && !groups.value && !groupError.value);

const levels = [{ value: '', label: 'All programs' }, ...PROGRAMS.map(({ value, label }) => ({ value: value as string, label }))];
const years = computed(() => PROGRAMS.filter((program) => !form.level || program.value === form.level).flatMap((program) => program.years));
const yearItems = computed(() => [{ value: '', label: 'All years' }, ...years.value.map((year) => ({ value: String(year), label: yearLabel(year) }))]);
watch(years, (list) => {
  if (!list.includes(Number(form.year))) form.year = '';
});
const groupItems = computed(() => [
  { value: '', label: 'All groups' },
  ...(groups.value ?? []).filter((group) => group.is_active && (!group.school || !props.school || group.school.uuid === props.school)).map((group) => ({ value: group.uuid, label: group.name })),
]);

const { data, error, isLoading, refresh, loadMore } = usePagedList<EnrollStudent>('/api/enrollment/students', () => (isWaiting.value
  ? null
  : { term: props.term.uuid, school: props.school, search: form.search.trim(), level: form.level, year_level: form.year, group: form.group, without: form.without ? '1' : '' }));
defineExpose({ refresh });
const isFiltered = computed(() => !!(form.search.trim() || form.level || form.year || form.group));

type InClass = EnrollStudent['classes'][number];
const removing = ref<{ student: EnrollStudent; item: InClass }>();
const remove = async () => {
  const { student, item } = removing.value!;
  await apiRequest(`/api/classes/${item.uuid}/students/${student.uuid}`, 'DELETE');
  // Ticked students keep their own copy of the row.
  chosen.value = chosen.value.map((one) => (one.uuid === student.uuid ? { ...one, classes: one.classes.filter(({ uuid }) => uuid !== item.uuid) } : one));
  useToast().success(`Removed ${student.name} from ${className(item.course, item.code)}.`);
  emit('changed');
  await refresh();
};
</script>

<template>
  <section aria-labelledby="enroll-students" class="overflow-hidden rounded-xl bg-app-card">
    <div class="space-y-4 p-4 sm:p-5">
      <h2 id="enroll-students" class="text-lg font-semibold">Students</h2>
      <AppSearch v-model="form.search" label="Find a student" placeholder="Search by name or student number" />
      <div class="grid gap-x-4 gap-y-3 sm:grid-cols-3">
        <AppCombobox v-model="form.level" label="Program" :items="levels" />
        <AppCombobox v-model="form.year" label="Year" :items="yearItems" :disabled="!years.length" />
        <AppCombobox v-model="form.group" label="Group" :items="groupItems" :search="groupItems.length > 8" />
      </div>
      <label class="!mt-2 flex min-h-11 w-fit cursor-pointer items-center gap-3 text-sm"><input v-model="form.without" type="checkbox" class="app-check" />Only without a class in this term</label>
    </div>

    <EnrollmentList v-model="chosen" :data="data" :error="error" :loading="isLoading" :read-only="!term.is_open" what="students" select-all @retry="refresh" @more="loadMore">
      <template #default="{ item }">
        <span class="block break-words font-medium">{{ item.name }}</span>
        <span class="block break-words text-sm text-app-muted">{{ item.student_number }}, {{ item.detail }}</span>
        <span v-if="!item.classes.length" class="block text-sm text-app-muted">No class yet</span>
      </template>
      <template #extra="{ item }">
        <ul v-if="item.classes.length" class="-mt-1 flex flex-wrap gap-2 px-4 pb-3 sm:px-5" :class="term.is_open ? 'ml-7' : ''" :aria-label="`Classes of ${item.name}`">
          <li v-for="one in item.classes" :key="one.uuid" :title="one.course.title" class="flex min-h-8 max-w-full items-center rounded-full bg-app-bg pl-3 text-xs font-medium" :class="term.is_open ? '' : 'pr-3'">
            <span class="min-w-0 break-words">{{ one.course.code }} - {{ one.code }}</span><span class="sr-only">, {{ one.course.title }}</span>
            <button v-if="term.is_open" type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-app-muted transition-colors hover:bg-app-line hover:text-app-ink" :aria-label="`Remove ${item.name} from ${className(one.course, one.code)}`" @click="removing = { student: item, item: one }"><AppIcon name="close" class="!size-3" /></button>
          </li>
        </ul>
      </template>
      <template #empty>
        <template v-if="isFiltered">No students match. Try part of a name or number, or other filters.</template>
        <template v-else-if="form.without">Every student{{ school ? ' of this school' : '' }} has a class in this term.</template>
        <template v-else>No students yet. <NuxtLink to="/admin/students" class="font-medium text-app-link underline underline-offset-4">Add students or import a list</NuxtLink></template>
      </template>
    </EnrollmentList>

    <EnrollmentRemove v-if="removing" :name="removing.student.name" :from="className(removing.item.course, removing.item.code)" :action="remove" @close="removing = undefined" />
  </section>
</template>
