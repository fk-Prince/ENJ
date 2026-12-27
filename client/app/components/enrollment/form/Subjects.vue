<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { AcademicStatus, EnrollmentSubjects, SubjectProblem, TermEnrollment } from '~/api/types';
import SubjectEarlier from './SubjectEarlier.vue';

/** Step 4: a whole section for a regular student, or classes one by one. The system suggests which, the registrar decides. */
const props = defineProps<{ enrollment: TermEnrollment; errors: Record<string, string> }>();

const STATUSES: { value: AcademicStatus; label: string; detail: string }[] = [
  { value: 'regular', label: 'Regular', detail: 'Takes a whole section' },
  { value: 'irregular', label: 'Irregular', detail: 'Takes subjects one by one' },
];
const id = useId();
const user = useUser();
const url = computed(() => `/api/term-enrollments/${props.enrollment.uuid}`);

const data = shallowRef<EnrollmentSubjects>();
const error = shallowRef<unknown>();
const form = reactive({ status: 'regular' as AcademicStatus, section: '', picked: [] as string[], reason: '' });
/** Until they chose something themselves, the suggestion is followed. */
const isDecided = ref(false);
/** What was chosen before, and can't be anymore. */
const gone = ref('');

const section = computed(() => data.value?.sections.find(({ code }) => code === form.section));
const chosen = computed(() => {
  const uuids = form.status === 'regular' ? section.value?.class_uuids ?? [] : form.picked;
  return data.value?.classes.filter(({ uuid }) => uuids.includes(uuid)) ?? [];
});

// Places
/** Courses where every class is full, so nobody can be added. */
const fullCourses = computed(() => data.value?.courses.filter(({ is_full }) => is_full) ?? []);
type Section = EnrollmentSubjects['sections'][number];
const classesOf = (item: Section) => data.value?.classes.filter(({ uuid }) => item.class_uuids.includes(uuid)) ?? [];
const fullIn = (item: Section) => fullCourses.value.filter((course) => classesOf(item).some((one) => one.course.uuid === course.uuid));
/** While other classes of its courses have places, a full section can still be chosen. */
const blocked = (item: Section) => fullIn(item).length > 0;
/** The reasons. A course can be in several sections. */
const blockedBy = computed(() => [...new Set(data.value?.sections.flatMap(fullIn).map(({ title }) => title))]);
const placesOf = (item: Section) => (item.is_full ? 0 : item.places);
const sectionNote = computed(() => {
  if (!section.value?.is_full || blocked(section.value)) return '';
  const full = chosen.value.filter(isClassFull);
  return otherPlaces('Section', section.value, data.value!.sections.filter((item) => !blocked(item)), placesOf)
    || (full.length && full.length < chosen.value.length ? `Section ${section.value.code} is full in ${full.map(({ course }) => course.title).join(', ')}.` : '');
});

const look = () => JSON.stringify([form.status, form.status === 'regular' ? form.section : [...form.picked].sort(), form.reason.trim()]);
const before = ref('');
/** Only what the person changed. What the page chose itself doesn't count. */
const isChanged = computed(() => look() !== before.value);

// The problems of what is chosen
const problems = shallowRef<SubjectProblem[]>([]);
/** From the moment something changed until the newest answer is there. */
const isChecking = ref(false);
const checkError = ref('');
/** The server found a problem that isn't known here. */
const wantsReason = ref(false);
const needsReason = computed(() => problems.value.length > 0 || wantsReason.value);
/** For screen readers, only when there is an answer. */
const spoken = ref('');
let latestCheck = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

const check = async (canReload = true) => {
  clearTimeout(timer);
  if (!data.value) return;
  // An answer that comes after a newer question is not about these classes anymore.
  const mine = ++latestCheck;
  const classes = chosen.value;
  checkError.value = '';
  if (!classes.length) {
    problems.value = [];
    wantsReason.value = false;
    isChecking.value = false;
    spoken.value = '';
    return;
  }
  isChecking.value = true;
  try {
    const { data: answer } = await apiRequest<{ data: { units: number; problems: SubjectProblem[] } }>(`${url.value}/subjects/check`, 'POST', { class_uuids: classes.map(({ uuid }) => uuid) });
    if (mine !== latestCheck) return;
    problems.value = answer.problems;
    wantsReason.value = false;
    spoken.value = `${answer.units} of ${data.value?.max_units} units. ${answer.problems.length ? counted(answer.problems.length, 'problem', 'problems') : 'No problems'}.`;
  } catch (failure) {
    if (mine !== latestCheck) return;
    // Something can't be chosen anymore, so show what still can.
    if (canReload && failure instanceof ApiError && failure.status === 422) {
      await reload();
      if (mine === latestCheck) isChecking.value = false;
      return;
    }
    checkError.value = `These subjects aren't checked. ${errorText(failure)}`;
  }
  isChecking.value = false;
};
watch(() => chosen.value.map(({ uuid }) => uuid).join(), () => {
  clearTimeout(timer);
  latestCheck++;
  isChecking.value = !!data.value;
  timer = setTimeout(() => check(), 300);
  // At once, so a check that starts right after a change is about that change.
}, { flush: 'sync' });

// Loading
/** Keeps what is chosen, as far as it can still be chosen. */
const accept = (next: EnrollmentSubjects) => {
  const wasChanged = isChanged.value;
  data.value = next;
  if (!isDecided.value) form.status = next.suggestion.status;
  const kept = form.picked.filter((uuid) => next.classes.some((item) => item.uuid === uuid));
  const lost = form.picked.length - kept.length;
  if (lost) {
    gone.value = lost === 1 ? "A class that was chosen isn't offered anymore, so it was taken out." : `${lost} classes that were chosen aren't offered anymore, so they were taken out.`;
    form.picked = kept;
  }
  // The system chooses the section, until someone does it themselves.
  const best = bestSection(next)?.code ?? '';
  const isReplaced = !!form.section && form.status === 'regular' && !next.sections.some(({ code }) => code === form.section);
  if (form.section && !next.sections.some(({ code }) => code === form.section)) {
    if (form.status === 'regular') gone.value = `Section ${form.section} isn't offered anymore${best ? `, so section ${best} was chosen` : ''}.`;
    form.section = best;
  } else if (!form.section || !isDecided.value) form.section = best;
  // Another section than the saved one still has to be saved.
  if (!wasChanged && !isReplaced) before.value = look();
};
let latestLoad = 0;
/** Loads everything again, and checks what is chosen. */
const refresh = async () => {
  const mine = ++latestLoad;
  error.value = undefined;
  try {
    const next = await loadData<EnrollmentSubjects>(`${url.value}/subjects`);
    if (mine !== latestLoad) return;
    accept(next);
  } catch (failure) {
    if (mine === latestLoad) error.value = failure;
    return;
  }
  await check(false);
};
let refreshing: Promise<void> | undefined;
const reload = () => {
  refreshing = refresh();
  return refreshing;
};

/** Starts with what is saved. */
const fill = () => {
  const { academic_status, classes = [], override_reason, problems: known } = props.enrollment;
  Object.assign(form, {
    status: academic_status ?? 'regular',
    section: props.enrollment.section ?? '',
    picked: academic_status === 'regular' ? [] : classes.map(({ uuid }) => uuid),
    reason: override_reason ?? '',
  });
  isDecided.value = !!academic_status;
  problems.value = known ?? [];
  data.value = undefined;
  // The server takes the status away when a chosen class was deleted.
  gone.value = !academic_status && classes.length ? 'A class that was chosen was deleted. Check the subjects again.' : '';
  before.value = look();
};
fill();
onMounted(reload);
// Step 1 decides which classes there are, and whose results count.
watch(() => {
  const { uuid, term, school, program, year_level, student_type, student } = props.enrollment;
  return [uuid, term.uuid, school.uuid, program.uuid, year_level, student_type, student?.uuid].join();
}, () => {
  fill();
  void reload();
});
// Credited subjects change the suggestion and the problems.
watch(() => props.enrollment.credits?.map(({ course }) => course.uuid).join(), reload);
onBeforeUnmount(() => {
  clearTimeout(timer);
  latestCheck++;
  latestLoad++;
});

// Choosing
const setStatus = (status: AcademicStatus) => {
  isDecided.value = true;
  gone.value = '';
  form.status = status;
};
const setSection = (code: string) => {
  isDecided.value = true;
  gone.value = '';
  form.section = code;
};
const picked = computed({
  get: () => form.picked,
  set: (uuids) => {
    isDecided.value = true;
    gone.value = '';
    form.picked = uuids;
  },
});

const sectionProblem = useFieldError(() => props.errors.section ?? (form.status === 'regular' ? listProblem(props.errors, 'class_uuids') : ''), () => [form.status, form.section].join());
const classProblem = useFieldError(() => (form.status === 'irregular' ? listProblem(props.errors, 'class_uuids') : ''), () => form.picked);
const statusProblem = useFieldError(() => props.errors.academic_status, () => form.status);

const suggestion = computed(() => {
  const { status, reasons } = data.value!.suggestion;
  return [`Suggested: ${status}.`, ...reasons.map((reason) => (/[.!?]$/.test(reason) ? reason : `${reason}.`))].join(' ');
});
const year = computed(() => yearLevelText(props.enrollment.program.level, props.enrollment.year_level));
const problemList = ref<HTMLElement>();

// Saving
const earlier = ref<InstanceType<typeof SubjectEarlier>>();
const refuse = (field: string, text: string) => new ApiError(text, { errors: { [field]: [text] } });
const save = async () => {
  // What is on the screen now is what they chose.
  isDecided.value = true;
  if (!(await earlier.value?.finish() ?? true)) throw new ApiError("A result of an earlier subject isn't saved. Please choose it again.");
  await refreshing;
  if (!data.value) throw new ApiError("The subjects aren't loaded yet. Please try again in a moment.");
  if (isChecking.value) await check();

  const { status } = form;
  if (!data.value.classes.length) throw new ApiError('There are no classes to choose from yet.');
  if (status === 'regular' && !section.value) throw refuse('section', data.value.sections.length ? 'Choose a section.' : 'There is no section to choose. Choose Irregular instead.');
  if (!chosen.value.length) throw refuse('class_uuids', 'Choose at least one class.');
  const reason = form.reason.trim();
  if (needsReason.value && !reason) throw refuse('override_reason', 'Say why these subjects are allowed.');

  const sent = look();
  try {
    const { data: saved } = await apiRequest<{ data: TermEnrollment }>(`${url.value}/subjects`, 'PUT', {
      academic_status: status,
      ...(status === 'regular' ? { section: form.section } : { class_uuids: chosen.value.map(({ uuid }) => uuid) }),
      override_reason: needsReason.value ? reason : null,
    });
    before.value = sent;
    return saved;
  } catch (failure) {
    // Something changed in the meantime, so show how it is now.
    if (failure instanceof ApiError && failure.status === 422) {
      await reload();
      wantsReason.value ||= 'override_reason' in failure.errors;
    }
    throw failure;
  }
};
defineExpose({ save, isChanged });
</script>

<template>
  <AppLoad :data="data" :error="error" what="subjects" @retry="reload">
    <div v-if="data" class="space-y-7">
      <p v-if="error" role="alert" class="flex flex-wrap items-center gap-x-4 text-sm text-app-danger">Couldn't load the newest subjects. <button type="button" class="min-h-11 font-medium underline underline-offset-4" @click="reload">Try again</button></p>
      <SubjectEarlier v-if="data.earlier.length" :key="enrollment.student?.uuid" ref="earlier" :url="url" :earlier="data.earlier" @changed="reload" />

      <div v-if="!data.classes.length" class="text-pretty">
        <p>{{ enrollment.program.name }} has no classes in {{ enrollment.term.name }} at {{ enrollment.school.name }} yet.</p>
        <p class="mt-1 text-sm text-app-muted"><template v-if="isAdminRole(user?.role)">Add them on the <NuxtLink to="/admin/classes" class="font-medium text-app-link underline underline-offset-4">Classes page</NuxtLink>.</template><template v-else>An admin adds them on the Classes page.</template></p>
        <button type="button" class="app-button mt-4" @click="reload">Look again</button>
      </div>

      <template v-else>
        <fieldset :aria-describedby="`${id}-suggestion${statusProblem ? ` ${id}-status` : ''}`">
          <legend class="app-label">Is this student regular or irregular?<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span></legend>
          <div class="mt-2 grid max-w-2xl gap-3 sm:grid-cols-2">
            <label
              v-for="item in STATUSES"
              :key="item.value"
              class="relative flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border-[1.5px] px-4 py-2.5 text-sm transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/50"
              :class="form.status === item.value ? 'border-primary-500 bg-primary-500/10' : 'border-app-line bg-app-bg hover:bg-app-raised'"
            >
              <input type="radio" class="sr-only" :name="`${id}-status`" :checked="form.status === item.value" :aria-invalid="!!statusProblem || (!!sectionProblem && !data.sections.length)" @change="setStatus(item.value)" />
              <span class="min-w-0"><span class="block font-semibold">{{ item.label }}</span><span class="block text-app-muted">{{ item.detail }}</span></span>
              <AppIcon v-if="form.status === item.value" name="check" class="ml-auto !size-4 text-app-link" />
            </label>
          </div>
          <p :id="`${id}-suggestion`" class="mt-2 break-words text-sm text-app-muted">{{ suggestion }}</p>
          <p v-if="statusProblem" :id="`${id}-status`" class="mt-1.5 text-xs text-app-danger">{{ statusProblem }}</p>
        </fieldset>

        <p v-if="gone" role="status" class="text-sm font-medium">{{ gone }}</p>

        <template v-if="form.status === 'regular'">
          <div v-if="!data.sections.length" class="text-pretty">
            <p>{{ year ? `No section of ${year} has classes` : 'No section has classes' }} in {{ enrollment.term.name }} yet.</p>
            <p class="mt-1 text-sm text-app-muted">Choose Irregular to take subjects one by one, or <template v-if="isAdminRole(user?.role)">add classes on the <NuxtLink to="/admin/classes" class="font-medium text-app-link underline underline-offset-4">Classes page</NuxtLink>.</template><template v-else>ask an admin to add classes on the Classes page.</template></p>
            <p v-if="sectionProblem" class="mt-1.5 text-xs text-app-danger">{{ sectionProblem }}</p>
          </div>
          <fieldset v-else :aria-describedby="sectionProblem ? `${id}-section` : undefined">
            <legend class="app-label">Section<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span></legend>
            <div class="mt-2 flex flex-wrap gap-3">
              <label
                v-for="item in data.sections"
                :key="item.code"
                class="relative flex min-h-11 min-w-0 items-center gap-3 rounded-lg border-[1.5px] px-4 py-2.5 text-sm transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/50"
                :class="form.section === item.code ? 'cursor-pointer border-primary-500 bg-primary-500/10' : blocked(item) ? 'cursor-not-allowed border-app-line bg-app-bg text-app-muted' : sectionProblem ? 'cursor-pointer border-app-danger bg-app-bg' : 'cursor-pointer border-app-line bg-app-bg hover:bg-app-raised'"
              >
                <input type="radio" class="sr-only" :name="`${id}-section`" :checked="form.section === item.code" :disabled="blocked(item) && form.section !== item.code" :aria-describedby="blocked(item) ? `${id}-blocked` : undefined" :aria-invalid="!!sectionProblem" @change="setSection(item.code)" />
                <span class="min-w-0"><span class="block break-words font-semibold">{{ item.code }}</span><span class="block text-app-muted">{{ counted(item.class_uuids.length, 'subject', 'subjects') }}, {{ counted(item.units, 'unit', 'units') }}</span><span v-if="placesOf(item) && !blocked(item)" class="block text-app-muted">{{ placesText(placesOf(item)!) }}</span></span>
                <CourseFullBadge v-if="item.is_full || blocked(item)" />
                <AppIcon v-if="form.section === item.code" name="check" class="!size-4 text-app-link" />
              </label>
            </div>
            <div v-if="blockedBy.length" :id="`${id}-blocked`" class="mt-2 space-y-1 text-pretty text-sm text-app-muted"><p v-for="title in blockedBy" :key="title">Every class of {{ title }} is full. Add a class or raise a maximum first.</p></div>
            <p role="status" class="text-pretty text-sm" :class="sectionNote ? 'mt-2' : ''">{{ sectionNote }}</p>
            <p v-if="sectionProblem" :id="`${id}-section`" class="mt-1.5 text-xs text-app-danger">{{ sectionProblem }}</p>
          </fieldset>
          <EnrollmentFormSubjectTable v-if="section" :classes="chosen" :max-units="data.max_units" :problems="problems" :caption="`Subjects of section ${section.code}`" />
        </template>
        <EnrollmentFormSubjectPicker v-else v-model="picked" :classes="data.classes" :full-courses="fullCourses.map(({ uuid }) => uuid)" :max-units="data.max_units" :problems="problems" :error="classProblem" @problems="problemList?.focus()" />
        <section v-if="form.status === 'irregular' && chosen.length" :aria-labelledby="`${id}-week`">
          <h3 :id="`${id}-week`" class="font-semibold">Weekly timetable</h3>
          <AppTimetable :classes="enrollmentTimes(chosen)" :none="TIME_FOLLOWS" class="mt-3" />
        </section>

        <p role="status" class="sr-only">{{ spoken }}</p>
        <div v-if="checkError" class="flex flex-wrap items-center gap-3"><AppAlert :message="checkError" /><button type="button" class="app-button" @click="check()">Check again</button></div>
        <div v-if="chosen.length && needsReason" class="max-w-3xl space-y-4">
          <section v-if="problems.length" ref="problemList" tabindex="-1" :aria-labelledby="`${id}-problems`" class="scroll-mt-20 rounded-lg bg-danger-light px-4 py-3 text-sm text-danger outline-none transition-opacity" :class="isChecking ? 'opacity-60' : ''" :aria-busy="isChecking">
            <h3 :id="`${id}-problems`" class="font-semibold">{{ counted(problems.length, 'problem', 'problems') }} with these subjects</h3>
            <ul class="mt-1 list-disc space-y-1 break-words pl-5"><li v-for="problem in problems" :key="problem.kind + problem.text">{{ problem.text }}</li></ul>
          </section>
          <AppInput v-model="form.reason" label="Reason to allow it" required :rows="3" :maxlength="500" :error="errors.override_reason" />
        </div>
      </template>
    </div>
  </AppLoad>
</template>
