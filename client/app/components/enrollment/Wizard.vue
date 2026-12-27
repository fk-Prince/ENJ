<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { TermEnrollment } from '~/api/types';

/** Enrolling one student, one step at a time. Each step is saved with Next, the first one makes the draft. */
const props = defineProps<{ enrollment?: TermEnrollment }>();
useHead({ htmlAttrs: { class: 'has-bar' } });

const route = useRoute();
const path = route.path;
const router = useRouter();
const REVIEW = ENROLLMENT_REVIEW_STEP;
const LIST = '/admin/enrollment';

/** As it is on the server now. */
const enrollment = shallowRef(props.enrollment);
const title = computed(() => (enrollment.value?.name ? `Enroll ${enrollment.value.name}` : 'Enroll a student'));
/** Saved steps can be opened again, and the first one that isn't saved yet. */
const reached = computed(() => (enrollment.value ? Math.min(enrollment.value.step + 1, REVIEW) : 1));

// Which step is open. It is in the address too, so the Back button of the browser goes one step back.
const asked = Number(route.query.step);
const isStep = (wanted: number) => Number.isInteger(wanted) && wanted >= 1 && wanted <= reached.value;
const first = isStep(asked) ? asked : reached.value;
const step = ref<number>(first);
/** What was typed in a step stays, also while another one is open. */
const opened = reactive(new Set<number>([first]));
/** Came from the summary to change one thing, so go back there. */
const returning = ref(reached.value === REVIEW && first !== REVIEW);

// The components of the steps, they send their own part
interface StepPart { save: () => Promise<TermEnrollment>; isChanged: boolean; isEmpty?: boolean }
const start = useTemplateRef<StepPart>('start');
const student = useTemplateRef<StepPart>('student');
const previousSchool = useTemplateRef<StepPart>('previousSchool');
const subjects = useTemplateRef<StepPart>('subjects');
const documents = useTemplateRef<StepPart>('documents');
const partOf = (wanted: number) => [start, student, previousSchool, subjects, documents][wanted - 1]?.value;
/** Steps with something that isn't saved. */
const changed = computed(() => [1, 2, 3, 4, 5].filter((wanted) => partOf(wanted)?.isChanged));

let isGone = false;
onBeforeUnmount(() => { isGone = true; });

const focusTitle = () => {
  document.getElementById('step-title')?.focus({ preventScroll: true });
  window.scrollTo({ top: 0 });
};
const show = async (next: number) => {
  opened.add(next);
  step.value = next;
  if (next === REVIEW) returning.value = false;
  await nextTick();
  focusTitle();
};
/** Where the page itself went last. Any other step comes from the Back or Forward button. */
let sentTo: number = first;
const go = async (next: number) => {
  sentTo = next;
  // The address first, so a quick press on Back never skips a step.
  await router.push({ query: { ...route.query, step: next } });
  if (!isGone) await show(next);
};
const clear = () => {
  errors.value = {};
  message.value = '';
  isStuck.value = false;
};
watch(() => route.query.step, (text) => {
  if (route.path !== path || !enrollment.value) return;
  const next = text === undefined ? first : Number(text);
  if (next === step.value || next === sentTo) return;
  if (!isStep(next)) {
    void router.replace({ query: { ...route.query, step: step.value } });
    return;
  }
  sentTo = next;
  clear();
  void show(next);
});
onMounted(() => {
  if (!enrollment.value) return;
  // Right after the draft was made, and for links to a step.
  if (route.query.step !== undefined) focusTitle();
  if (asked !== first) void router.replace({ query: { ...route.query, step: first } });
});

// Saving
const { saving, message, errors, submit } = useForm();
/** From a click until the next step is there, so a second click does nothing. */
const isBusy = ref(false);
const once = async (action: () => Promise<unknown>) => {
  if (isBusy.value) return;
  isBusy.value = true;
  try {
    await action();
  } finally {
    isBusy.value = false;
  }
};
const NONE = {};
const errorsOf = (wanted: number) => (step.value === wanted ? errors.value : NONE);

/** It was submitted or deleted in the meantime, so nothing here can be saved anymore. */
const isStuck = ref(false);
const watchStuck = async <T,>(action: () => Promise<T>) => {
  try {
    return await action();
  } catch (error) {
    isStuck.value = !!enrollment.value && error instanceof ApiError && [404, 409].includes(error.status ?? 0);
    throw error;
  }
};

const box = ref<HTMLElement>();
/** Whether each problem can be seen at a field. If not, the message on top has to say it. */
const isMarked = ref(false);
const focusProblem = async () => {
  // While it is busy, nothing in the step can get the focus.
  isBusy.value = false;
  await nextTick();
  await nextTick();
  const wrong = [...(box.value?.querySelectorAll<HTMLElement>('[aria-invalid=true]') ?? [])].filter((field) => field.checkVisibility());
  isMarked.value = wrong.length > 0 && wrong.length >= Object.keys(errors.value).length;
  if (wrong[0]) wrong[0].focus();
  else focusTitle();
};
const problem = computed(() => {
  const texts = [...new Set(Object.values(errors.value))];
  if (!texts.length || !message.value) return message.value;
  if (!isMarked.value) return texts.join(' ');
  return texts.length === 1 ? 'Please check the marked field.' : 'Please check the marked fields.';
});

/** What a step was filled in for. When that changes, what was typed there doesn't fit anymore. */
const basisOf = (wanted: number, { student: chosen, student_type, term, school, program, year_level, credits }: TermEnrollment) => JSON.stringify([
  chosen?.uuid,
  ...(wanted === 4 ? [term.uuid, school.uuid, program.uuid, year_level, credits] : []),
  ...(wanted === 5 ? [student_type] : []),
]);
/** The server may have cleared or filled in other steps, so those start again from what is saved. */
const keep = (saved: TermEnrollment, from: number) => {
  const old = enrollment.value;
  const unsaved = changed.value;
  enrollment.value = saved;
  const { [ENROLLMENT_STEPS[from - 1]!.id]: _, ...problemsLeft } = submitProblems.value;
  submitProblems.value = problemsLeft;
  for (const other of [...opened]) {
    if (other !== from && (!unsaved.includes(other) || !old || basisOf(other, old) !== basisOf(other, saved))) opened.delete(other);
  }
};
/** Sends the open step. Answers the enrollment, or shows what is wrong. */
const save = async () => {
  const from = step.value;
  isStuck.value = false;
  let saved: TermEnrollment | undefined;
  const isFine = await submit(() => watchStuck(async () => {
    const part = partOf(from);
    if (!part) throw new ApiError("This step isn't loaded yet. Please try again in a moment.");
    saved = await part.save();
  }));
  if (isGone) return;
  if (isFine && saved) {
    keep(saved, from);
    return saved;
  }
  // The Back button was pressed while it was saving.
  if (step.value !== from) {
    const [found, text, stuck] = [errors.value, message.value, isStuck.value];
    await go(from);
    [errors.value, message.value, isStuck.value] = [found, text, stuck];
  }
  await focusProblem();
};
/** Nothing is left to ask about. */
const isFinished = ref(false);
const leaveTo = async (to: string, replace = false) => {
  isFinished.value = true;
  await navigateTo(to, { replace });
};
/** The saved step starts again from the server's answer the next time it is open. */
const moveOn = async (from: number, to: number) => {
  await go(to);
  if (step.value !== from) opened.delete(from);
  // Asked while it was saving, and now there is nothing to lose.
  if (!changed.value.length) leavingTo.value = '';
};
const next = () => once(async () => {
  const from = step.value;
  const isNew = !enrollment.value;
  const saved = await save();
  if (!saved) return;
  // Not pushed: with the Back button, step 1 would make a second draft.
  if (isNew) await leaveTo(enrollmentEditPath(saved.uuid, 2), true);
  else await moveOn(from, returning.value ? Math.min(saved.step + 1, REVIEW) : from + 1);
});
/** Without saving. What was typed stays on the page. */
const open = async (wanted: number) => {
  clear();
  await go(wanted);
};
/** Forward from the progress bar saves too, so the later steps and the summary fit what was typed. */
const jump = (wanted: number) => once(async () => {
  const from = step.value;
  if (wanted < from || !changed.value.includes(from)) return open(wanted);
  if (await save()) await moveOn(from, Math.min(wanted, reached.value));
});
const edit = (wanted: number) => once(async () => {
  returning.value = true;
  await open(wanted);
});
/** Opens a step that was left with changes in it. Answers whether there was one. */
const showChanged = async (from: number) => {
  const left = changed.value.find((wanted) => wanted !== from);
  if (left === undefined) return false;
  returning.value = reached.value === REVIEW;
  // An earlier step may have to be filled in again first.
  await moveOn(from, Math.min(left, reached.value));
  message.value = `What you changed in ${ENROLLMENT_STEPS[left - 1]!.title.toLowerCase()} isn't saved yet. Check it and save it first.`;
  return true;
};
const saveAndClose = () => once(async () => {
  const from = step.value;
  // Nothing was typed here, so there is nothing to save or to check.
  const isSame = !!enrollment.value && !changed.value.includes(from);
  const saved = isSame ? enrollment.value : await save();
  if (!saved || await showChanged(from)) return;
  if (!isSame) useToast().success(saved.status === 'draft' ? 'Draft saved.' : 'Changes saved.', saved.status === 'draft' ? 'You can finish it later from the Enrollment page.' : undefined);
  await leaveTo(saved.status === 'draft' ? LIST : enrollmentPath(saved.uuid));
});

// Submitting. The server checks every step again and answers per step what is wrong.
const submitProblems = ref<Record<string, string>>({});
const send = () => once(async () => {
  if (await showChanged(REVIEW)) return;
  isStuck.value = false;
  submitProblems.value = {};
  let found: Record<string, string[]> = {};
  let saved: TermEnrollment | undefined;
  const isFine = await submit(() => watchStuck(async () => {
    try {
      saved = (await apiRequest<{ data: TermEnrollment }>(`/api/term-enrollments/${enrollment.value!.uuid}/submit`, 'POST')).data;
    } catch (error) {
      if (error instanceof ApiError) found = error.errors;
      throw error;
    }
  }));
  if (isGone) return;
  if (isFine && saved) {
    useToast().success(saved.name ? `Submitted the enrollment of ${saved.name}.` : 'Submitted the enrollment.');
    await leaveTo(enrollmentPath(saved.uuid));
    return;
  }
  const wrong = ENROLLMENT_STEPS.filter(({ id }) => found[id]?.length);
  submitProblems.value = Object.fromEntries(wrong.map(({ id }) => [id, [...new Set(found[id])].join(' ')]));
  errors.value = {};
  if (wrong.length) message.value = `Not submitted yet. Please correct what is marked below: ${wrong.map(({ title: name }) => name.toLowerCase()).join(', ')}.`;
  focusTitle();
});

const canSkip = computed(() => step.value === 3 && !returning.value && !!previousSchool.value?.isEmpty);
const { leavingTo, leave } = useLeaving(() => !isFinished.value && changed.value.length > 0);
</script>

<template>
  <!-- Fills the page below the top bar, up to its edges. The buttons stay in sight at the bottom. -->
  <div class="-mx-4 -mb-14 flex min-h-[calc(100dvh-5.25rem)] flex-col bg-app-card px-4 pt-5 sm:-mx-7 sm:px-7">
    <h1 class="flex min-h-11 min-w-0 items-center text-2xl font-semibold"><span class="min-w-0 break-words">{{ title }}</span></h1>
    <div ref="box" class="mt-3 flex flex-1 flex-col">
      <SchoolProgress :steps="ENROLLMENT_STEPS" :step="step" :reached="reached" @open="jump" />

      <div v-if="enrollment?.status === 'returned' && enrollment.return_note" class="mt-6 flex items-start gap-3 rounded-lg bg-app-raised px-4 py-3 text-sm">
        <AppIcon name="undo" class="mt-px !size-[1.125rem]" />
        <p class="min-w-0 whitespace-pre-line break-words"><span class="font-semibold">Returned for correction:</span> {{ enrollment.return_note }}</p>
      </div>
      <AppAlert :message="problem" class="mt-6" />
      <NuxtLink v-if="isStuck && problem && enrollment" :to="LIST" class="mt-1 inline-flex min-h-11 items-center self-start text-sm font-medium text-app-link underline underline-offset-4">Go to Enrollment</NuxtLink>

      <form novalidate class="mt-7 flex flex-1 flex-col" @submit.prevent="step === REVIEW ? send() : next()">
        <!-- Nothing can be typed while it is saving, it would get lost. -->
        <div :inert="isBusy">
          <div v-if="opened.has(1)" v-show="step === 1"><EnrollmentFormStart ref="start" :enrollment="enrollment" :errors="errorsOf(1)" /></div>
          <template v-if="enrollment">
            <div v-if="opened.has(2)" v-show="step === 2"><EnrollmentFormStudent ref="student" :enrollment="enrollment" :errors="errorsOf(2)" /></div>
            <div v-if="opened.has(3)" v-show="step === 3"><EnrollmentFormPreviousSchool ref="previousSchool" :enrollment="enrollment" :errors="errorsOf(3)" /></div>
            <div v-if="opened.has(4)" v-show="step === 4"><EnrollmentFormSubjects ref="subjects" :enrollment="enrollment" :errors="errorsOf(4)" /></div>
            <div v-if="opened.has(5)" v-show="step === 5"><EnrollmentFormDocuments ref="documents" :enrollment="enrollment" :errors="errorsOf(5)" /></div>
            <EnrollmentFormReview v-if="step === REVIEW" :enrollment="enrollment" :problems="submitProblems" @edit="edit" />
          </template>
        </div>

        <div class="-mx-4 mt-auto px-4 pt-8 sm:sticky sm:bottom-0 sm:z-10 sm:-mx-7 sm:px-7">
          <div class="-mx-4 flex flex-wrap-reverse items-center gap-3 border-t border-app-line bg-app-card px-4 py-4 sm:-mx-7 sm:px-7">
            <NuxtLink v-if="!enrollment" :to="LIST" class="app-button !px-6">Cancel</NuxtLink>
            <button type="button" class="app-button !px-6" :disabled="isBusy" @click="saveAndClose">Save and close</button>
            <p v-if="step === 1" class="text-xs text-app-muted"><span class="text-app-danger" aria-hidden="true">*</span> Required</p>
            <div class="ml-auto flex flex-wrap items-center justify-end gap-3">
              <button v-if="canSkip" type="button" class="app-button !px-6" :disabled="isBusy" @click="next">Skip for now</button>
              <button v-if="step > 1" type="button" class="app-button !px-6" :disabled="isBusy" @click="jump(step - 1)">Previous</button>
              <button type="submit" class="pill-primary disabled:opacity-60" :disabled="isBusy">{{ saving ? 'Please wait…' : step === REVIEW ? 'Submit enrollment' : returning ? 'Back to review' : 'Next' }}</button>
            </div>
          </div>
        </div>
      </form>
    </div>

    <AppDialog v-if="leavingTo" title="Discard changes?" @close="leavingTo = ''">
      <p class="leading-relaxed text-app-muted">What you changed here isn't saved yet.</p>
      <template #buttons>
        <button type="button" class="app-button !px-6" @click="leavingTo = ''">Keep editing</button>
        <button type="button" class="pill bg-danger text-white hover:brightness-90" @click="leave()">Discard</button>
      </template>
    </AppDialog>
  </div>
</template>
