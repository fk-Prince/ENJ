<script setup lang="ts">
import type { ClassRow, EnrollStudent } from '~/api/types';

/** Many students into many classes at once. The enrollment of one student is on the page above this one. */
definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Put students in classes | ENJ Universal Skills Development Institute' });

const route = useRoute();
const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
const { terms, data: termData, error: termError, load: loadTerms, currentTerm } = useTerms();
const { schools, data: schoolData, error: schoolError, load: loadSchools, hasMany } = useSchools();

const termId = ref('');
const schoolId = ref('');
const term = computed(() => terms.value.find((item) => item.uuid === termId.value));
const termItems = computed(() => terms.value.map((item) => ({ value: item.uuid, label: item.name, detail: item.is_open ? undefined : 'Closed' })));
const schoolItems = computed(() => schools.value.map((item) => ({ value: item.uuid, label: item.name, detail: item.code })));

const students = ref<EnrollStudent[]>([]);
const classes = ref<ClassRow[]>([]);
const ready = ref(false);
const problem = ref('');

/** The address can ask for a class (?class=id), and a school. */
const start = async () => {
  await Promise.all([loadTerms(), loadSchools()]);
  if (!termData.value || !schoolData.value) return;
  const id = String(route.query.class ?? '');
  let asked: ClassRow | undefined;
  if (id) {
    try {
      asked = (await loadAll<ClassRow>('/api/classes')).find((item) => isSameId(item.uuid, id));
      if (!asked) problem.value = "The class of this link was removed, or you don't have access to it.";
    } catch (error) {
      problem.value = errorText(error);
    }
  }
  termId.value = (asked?.term ?? currentTerm.value ?? terms.value[0])?.uuid ?? '';
  if (hasMany.value) schoolId.value = asked?.school?.uuid ?? (schools.value.find((item) => isSameId(item.uuid, String(route.query.school ?? ''))) ?? schools.value[0]!).uuid;
  if (asked?.term.is_open) classes.value = [asked];
  ready.value = true;
};
onMounted(start);

/** Another term or school has other classes and students, so nothing stays selected. */
const change = (to: { term?: string; school?: string }) => {
  termId.value = to.term ?? termId.value;
  schoolId.value = to.school ?? schoolId.value;
  students.value = [];
  classes.value = [];
  problem.value = '';
  message.value = '';
};

const MOST_STUDENTS = 500;
const MOST_CLASSES = 30;
const tooMany = computed(() => {
  if (students.value.length > MOST_STUDENTS) return `You can choose up to ${MOST_STUDENTS} students at a time.`;
  return classes.value.length > MOST_CLASSES ? `You can choose up to ${MOST_CLASSES} classes at a time.` : '';
});
/** Students who are in another class of a course that is chosen now. */
const moving = computed(() => students.value.filter((student) => student.classes.some((has) => classes.value.some((item) => item.course.uuid === has.course.uuid && item.uuid !== has.uuid))));
const movingText = computed(() => {
  const [first, ...others] = moving.value;
  if (!first) return '';
  return others.length
    ? `${moving.value.length} of them are in another class of these courses now. They move to the class you chose.`
    : `${first.name} is in another class of these courses now, and moves to the class you chose.`;
});
const target = computed(() => (classes.value.length === 1 ? className(classes.value[0]!.course, classes.value[0]!.code) : counted(classes.value.length, 'class', 'classes')));

const studentList = useTemplateRef('studentList');
const classList = useTemplateRef('classList');
const { saving, message, errors, submit } = useForm();
watch([students, classes], () => {
  message.value = '';
});
const enroll = async () => {
  const who = students.value.length === 1 ? `${students.value[0]!.name} is` : `${students.value.length} students are`;
  const title = `${who} now in ${target.value}.`;
  let result = { enrolled: 0, moved: 0 };
  const done = await submit(async () => {
    result = await apiRequest('/api/enrollments', 'POST', { student_uuids: students.value.map((item) => item.uuid), class_uuids: classes.value.map((item) => item.uuid) });
  });
  if (!done) {
    // The places may be gone since the list was loaded.
    if (errors.value.class_uuids) void classList.value?.refresh();
    return;
  }
  const details = [
    ...(result.enrolled ? [counted(result.enrolled, 'new place in a class', 'new places in classes')] : []),
    ...(result.moved ? [`${result.moved} moved from another class`] : []),
  ];
  useToast().success(title, details.length ? `${details.join(', ')}.` : 'They were there already.');
  students.value = [];
  classes.value = [];
  void studentList.value?.refresh();
  void classList.value?.refresh();
};
</script>

<template>
  <div>
    <EnrollmentBack />
    <h1 class="mt-1 text-2xl font-semibold">Put students in classes</h1>

    <AppLoad :data="ready" :error="termError || schoolError" what="the terms and schools" class="mt-6" @retry="start">
      <p v-if="!term" class="app-card mt-6 text-app-muted">
        There is no term yet. Classes belong to a term, like a school year or a semester.
        <NuxtLink v-if="isAdmin" to="/admin/terms" class="font-medium text-app-link underline underline-offset-4">Add a term</NuxtLink><template v-else>An admin adds it.</template>
      </p>
      <template v-else>
        <div class="mt-3 flex flex-wrap gap-4">
          <AppCombobox :model-value="termId" label="Term" :items="termItems" :search="termItems.length > 8" :disabled="saving" class="w-full sm:w-72" @update:model-value="change({ term: $event })" />
          <AppCombobox v-if="hasMany" :model-value="schoolId" label="School" :items="schoolItems" :search="schoolItems.length > 8" :disabled="saving" class="w-full sm:w-72" @update:model-value="change({ school: $event })" />
        </div>
        <p v-if="!term.is_open" class="mt-4 flex items-start gap-3 rounded-lg bg-app-raised px-4 py-3 text-sm"><AppIcon name="lock" class="mt-px !size-[1.125rem]" />{{ term.name }} is closed. You can look at it, but nobody can be added or removed.</p>
        <AppAlert :message="problem" class="mt-4" />

        <div :key="`${termId} ${schoolId}`" class="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,6fr)_minmax(0,5fr)]">
          <EnrollmentStudents ref="studentList" v-model="students" :term="term" :school="schoolId" @changed="classList?.refresh()" />
          <EnrollmentClasses ref="classList" v-model="classes" :term="term" :school="schoolId" :students="students" />
        </div>

        <!-- Stays in view, also on a phone where the classes come after the students. -->
        <div v-if="term.is_open" class="sticky bottom-3 z-10 mt-5 rounded-xl border border-app-line bg-app-card p-4 shadow-[0_12px_32px_rgb(8_30_54/0.3)] sm:px-5">
          <AppAlert :message="message" class="mb-3" />
          <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
            <div role="status" class="min-w-0 flex-1 basis-48">
              <p class="font-semibold">{{ students.length || classes.length ? `${counted(students.length, 'student', 'students')} into ${target}` : 'Choose students and classes' }}</p>
              <p v-if="tooMany" class="mt-0.5 text-pretty text-sm text-app-danger">{{ tooMany }}</p>
              <p v-else-if="movingText" class="mt-0.5 text-pretty text-sm text-app-muted">{{ movingText }}</p>
            </div>
            <button type="button" class="pill-primary disabled:cursor-not-allowed disabled:opacity-60" :disabled="saving || !students.length || !classes.length || !!tooMany" @click="enroll">{{ saving ? 'Please wait…' : 'Put in classes' }}</button>
          </div>
        </div>
      </template>
    </AppLoad>
  </div>
</template>
