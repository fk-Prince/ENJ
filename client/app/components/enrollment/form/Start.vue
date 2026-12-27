<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { Program, StudentRecord, StudentType, Term, TermEnrollment } from '~/api/types';
import type { IconName } from '~/components/app/Icon.vue';

/** Step 1. Without an enrollment, saving makes the draft. */
const props = defineProps<{ enrollment?: TermEnrollment; errors: Record<string, string> }>();
const old = props.enrollment;

const user = useUser();
const asked = String(useRoute().query.school ?? '');
const { schools, data: schoolData, error: schoolError, load: loadSchools, hasMany } = useSchools();
const { terms, data: termData, error: termError, load: loadTerms, currentTerm } = useTerms();
const { data: programs, error: programError, refresh: loadPrograms } = useApi<Program[]>('/api/programs');
const isReady = computed(() => !!schoolData.value && !!termData.value && !!programs.value);
const retry = () => Promise.all([loadSchools(), loadTerms(), ...(programs.value ? [] : [loadPrograms()])]);

const ICONS: Record<StudentType, IconName> = { new: 'plus', old: 'user', returnee: 'undo', transferee: 'school' };
const form = reactive({
  student_type: (old?.student_type ?? '') as StudentType | '',
  school_uuid: old?.school.uuid ?? '',
  program_uuid: old?.program.uuid ?? '',
  year_level: old?.year_level ?? null as number | null,
  term_uuid: old?.term.uuid ?? '',
});
/** The one of the enrollment has no more than this until their record is loaded. */
type Chosen = Pick<StudentRecord, 'uuid' | 'name' | 'student_number'> & Partial<StudentRecord>;
const student = shallowRef<Chosen | undefined>(old?.student ?? undefined);

const look = () => JSON.stringify([form, hasRecord(form.student_type) ? student.value?.uuid : null]);
const before = ref(look());
const isChanged = computed(() => look() !== before.value);

// School years and terms
const openTerms = computed(() => terms.value.filter(({ is_open }) => is_open));
const schoolYear = ref<number | null>(null);
const termsOf = (year: number | null) => openTerms.value.filter(({ starts_on }) => schoolYearOf(starts_on) === year);
const schoolYearItems = computed(() => [...new Set(openTerms.value.map(({ starts_on }) => schoolYearOf(starts_on)))].sort((a, b) => b - a).map((value) => ({ value: value as number | null, label: schoolYearText(value) })));
const termItems = computed(() => termsOf(schoolYear.value).map(({ uuid, name }) => ({ value: uuid, label: name })));
const closedTerm = computed(() => (old && !form.term_uuid ? terms.value.find(({ uuid, is_open }) => uuid === old.term.uuid && !is_open) : undefined));

// Programs that this school offers
const school = computed(() => schools.value.find(({ uuid }) => uuid === form.school_uuid));
/** Of a school without levels it isn't known yet what it offers. */
const isOffered = (level: Program['level']) => !!school.value && (level === 'tech_voc' || !school.value.levels.length || (school.value.levels as Program['level'][]).includes(level));
const offered = computed(() => (programs.value ?? [])
  .filter(({ uuid, level, is_active }) => (is_active || uuid === old?.program.uuid) && isOffered(level))
  .sort((a, b) => PROGRAMS.findIndex(({ value }) => value === a.level) - PROGRAMS.findIndex(({ value }) => value === b.level) || a.name.localeCompare(b.name)));
const programItems = computed(() => offered.value.map(({ uuid, name, code, level }) => ({ value: uuid, label: name, detail: `${levelLabel(level)}, ${code}` })));
const program = computed(() => offered.value.find(({ uuid }) => uuid === form.program_uuid));

const yearsOf = (item?: Program) => {
  if (item?.level === 'senior_high') return [11, 12];
  return item?.level === 'college' ? Array.from({ length: item.years }, (_, index) => index + 1) : [];
};
const yearItems = computed(() => yearsOf(program.value).map((year) => ({ value: year as number | null, label: yearLevelText(program.value!.level, year) })));

/** Chosen by hand, so the page doesn't fill it in anymore. */
let isOwnYear = !!old;
/** The year they were in, or the next one when a new school year has started. */
const fillYear = () => {
  const record = student.value;
  if (isOwnYear || !hasRecord(form.student_type) || !record?.year_level || !program.value || record.level !== program.value.level) return;
  const last = terms.value.find(({ name }) => name === record.last_term);
  const isNextYear = !!last && !!schoolYear.value && schoolYear.value > schoolYearOf(last.starts_on);
  form.year_level = Math.min(record.year_level + (isNextYear ? 1 : 0), Math.max(...yearsOf(program.value)));
};
const setYear = (year: number | null) => {
  isOwnYear = true;
  form.year_level = year;
};
const setProgram = (uuid: string) => {
  if (uuid === form.program_uuid) return;
  form.program_uuid = uuid;
  if (!yearsOf(program.value).includes(form.year_level ?? 0)) {
    form.year_level = null;
    isOwnYear = false;
  }
  fillYear();
};
const setSchool = (uuid: string) => {
  form.school_uuid = uuid;
  if (form.program_uuid && !program.value) setProgram('');
};
const setSchoolYear = (year: number | null) => {
  if (year === schoolYear.value) return;
  schoolYear.value = year;
  const choices = termsOf(year);
  form.term_uuid = (choices.length === 1 ? choices[0] : choices.find(({ uuid }) => uuid === currentTerm.value?.uuid))?.uuid ?? '';
  fillYear();
};

/** What the page can fill in itself. That doesn't count as a change. */
const start = () => {
  const isUntouched = !isChanged.value;
  if (!form.school_uuid) form.school_uuid = schools.value.find(({ uuid }) => schools.value.length === 1 || isSameId(uuid, asked))?.uuid ?? '';
  const term: Term | undefined = form.term_uuid ? openTerms.value.find(({ uuid }) => uuid === form.term_uuid) : currentTerm.value;
  form.term_uuid = term?.uuid ?? '';
  schoolYear.value = term ? schoolYearOf(term.starts_on) : null;
  if (isUntouched) before.value = look();
};
// Once the page is there: the server draws it before the lists have arrived.
onMounted(() => {
  const stop = watch(isReady, (ready) => {
    if (!ready) return;
    start();
    void nextTick(() => stop());
  }, { immediate: true });
});

// Someone who was here before
const finder = useTemplateRef('finder');
const another = ref<HTMLButtonElement>();
const choose = async (record: StudentRecord) => {
  student.value = record;
  isOwnYear = false;
  if (schools.value.some(({ uuid }) => uuid === record.school.uuid)) setSchool(record.school.uuid);
  if (record.program && offered.value.some(({ uuid }) => uuid === record.program!.uuid)) setProgram(record.program.uuid);
  fillYear();
  await nextTick();
  another.value?.focus();
};
const chooseAnother = async () => {
  student.value = undefined;
  await nextTick();
  finder.value?.focus();
};
/** The rest of their record, only to show it. */
onMounted(async () => {
  if (!old?.student) return;
  const { data } = await apiRequest<{ data: StudentRecord[] }>('/api/enrollment/records', 'GET', { search: old.student.student_number }).catch(() => ({ data: [] }));
  const record = data.find(({ uuid }) => uuid === old.student!.uuid);
  if (record && student.value?.uuid === record.uuid) student.value = record;
});
const studentFacts = computed(() => {
  const { student_number, level, year_level, program: last, school: at, last_term } = student.value ?? {};
  return [
    { label: 'Student number', value: student_number },
    { label: 'Last program', value: last?.name },
    { label: 'Last year', value: level && (yearLevelText(level, year_level ?? null) || levelLabel(level)) },
    { label: 'School', value: at?.name },
    { label: 'Last term', value: last_term },
  ].filter(({ value }) => value);
});

// A field that waits for another one can't be filled in yet, so then the other one is marked.
const schoolProblem = computed(() => props.errors.school_uuid ?? (props.errors.program_uuid && !form.school_uuid ? 'Choose a school.' : ''));

const id = useId();
const typeProblem = useFieldError(() => props.errors.student_type, () => form.student_type);
const studentProblem = useFieldError(() => props.errors.student_uuid, () => `${student.value?.uuid} ${form.term_uuid}`);

defineExpose({
  isChanged,
  save: async () => {
    if (!isReady.value) throw new ApiError("The schools, programs and terms aren't loaded yet. Please try again in a moment.");
    const fields = {
      ...Object.fromEntries(Object.entries(form).map(([name, value]) => [name, value || null])),
      ...(hasRecord(form.student_type) ? { student_uuid: student.value?.uuid ?? null } : {}),
    };
    // Not `old`: the draft could have been made just now.
    const draft = props.enrollment;
    const { data } = await apiRequest<{ data: TermEnrollment }>(draft ? `/api/term-enrollments/${draft.uuid}/start` : '/api/term-enrollments', draft ? 'PUT' : 'POST', fields);
    return data;
  },
});
</script>

<template>
  <AppLoad :data="isReady" :error="schoolError || termError || programError" what="schools, programs and terms" @retry="retry">
    <div v-if="!openTerms.length" class="mb-6 rounded-lg bg-app-raised px-4 py-3 text-sm">
      There is no open term to enroll in.
      <NuxtLink v-if="isAdminRole(user?.role)" to="/admin/terms" class="font-medium text-app-link underline underline-offset-4">Go to Terms</NuxtLink><template v-else>Ask an admin to add or open one.</template>
    </div>
    <p v-else-if="closedTerm" class="mb-6 rounded-lg bg-app-raised px-4 py-3 text-sm">{{ closedTerm.name }} is closed now. Choose an open term below.</p>

    <fieldset :aria-describedby="typeProblem ? `${id}-type` : undefined">
      <legend class="app-label">Student type<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span></legend>
      <div class="mt-1.5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <label
          v-for="type in STUDENT_TYPES" :key="type.value"
          class="relative flex min-h-16 cursor-pointer items-center gap-3 rounded-lg border-[1.5px] px-4 py-3 text-sm transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/50"
          :class="form.student_type === type.value ? 'border-primary-500 bg-primary-500/10' : typeProblem ? 'border-app-danger bg-app-bg' : 'border-app-line bg-app-bg hover:bg-app-raised'"
        >
          <input v-model="form.student_type" type="radio" :name="`${id}-type`" :value="type.value" required class="sr-only" :aria-invalid="!!typeProblem" />
          <AppIcon :name="ICONS[type.value]" :class="form.student_type === type.value ? 'text-app-link' : 'text-app-muted'" />
          <span class="min-w-0"><span class="block font-semibold">{{ type.label }}</span><span class="block text-app-muted">{{ type.detail }}</span></span>
          <AppIcon v-if="form.student_type === type.value" name="check" class="ml-auto !size-4 text-app-link" />
        </label>
      </div>
      <p v-if="typeProblem" :id="`${id}-type`" class="mt-1.5 text-xs text-app-danger">{{ typeProblem }}</p>
    </fieldset>

    <div v-if="hasRecord(form.student_type)" class="mt-6">
      <EnrollmentFormFindStudent v-if="!student" ref="finder" :error="studentProblem" @choose="choose" />
      <section v-else :aria-labelledby="`${id}-student`" class="rounded-lg bg-app-raised px-4 py-4 sm:px-5">
        <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
          <div class="min-w-0">
            <h3 :id="`${id}-student`" class="break-words font-semibold">{{ student.name }}</h3>
            <p v-if="student.is_active === false" class="mt-0.5 text-sm text-app-muted">This account is inactive now.</p>
          </div>
          <button ref="another" type="button" class="app-button !bg-app-card" :aria-invalid="!!studentProblem" :aria-describedby="studentProblem ? `${id}-student-note` : undefined" @click="chooseAnother">Choose another student</button>
        </div>
        <dl class="mt-3 grid gap-x-8 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
          <div v-for="fact in studentFacts" :key="fact.label" class="min-w-0"><dt class="text-app-muted">{{ fact.label }}</dt><dd class="mt-0.5 break-words font-medium">{{ fact.value }}</dd></div>
        </dl>
        <p v-if="studentProblem" :id="`${id}-student-note`" class="mt-3 text-sm text-app-danger">{{ studentProblem }}</p>
      </section>
    </div>

    <div class="mt-6 grid gap-x-8 gap-y-6 border-t border-app-line pt-6 sm:grid-cols-2 xl:grid-cols-3">
      <AppCombobox v-if="hasMany" :model-value="form.school_uuid" label="School" required :items="schools.map(({ uuid, name, code }) => ({ value: uuid, label: name, detail: code }))" :search="schools.length > 8" placeholder="Choose a school" :error="schoolProblem" @update:model-value="setSchool" />
      <AppCombobox :model-value="form.program_uuid" label="Program" required :items="programItems" :search="programItems.length > 8" :disabled="!form.school_uuid" :placeholder="form.school_uuid ? 'Choose a program' : 'Choose the school first'" empty="This school has no active programs" :error="form.school_uuid ? errors.program_uuid : ''" @update:model-value="setProgram" />
      <AppCombobox v-if="program?.level !== 'tech_voc'" :model-value="form.year_level" :label="!program ? 'Year or grade level' : program.level === 'college' ? 'Year level' : 'Grade level'" required :items="yearItems" :disabled="!program" :placeholder="program ? 'Choose one' : 'Choose the program first'" :error="errors.year_level" @update:model-value="setYear" />
    </div>
    <p v-if="!hasMany && errors.school_uuid" role="alert" class="mt-1.5 text-xs text-app-danger">{{ errors.school_uuid }}</p>
    <div class="mt-6 grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
      <AppCombobox :model-value="schoolYear" label="School year" required :items="schoolYearItems" :disabled="!openTerms.length" placeholder="Choose a school year" :error="schoolYear === null ? errors.term_uuid : ''" @update:model-value="setSchoolYear" />
      <AppCombobox v-model="form.term_uuid" label="Semester or term" required :items="termItems" :disabled="schoolYear === null" :placeholder="schoolYear === null ? 'Choose the school year first' : 'Choose a term'" :error="schoolYear === null ? '' : errors.term_uuid" />
    </div>
  </AppLoad>
</template>
