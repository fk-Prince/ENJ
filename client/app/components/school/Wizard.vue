<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { School, SchoolDraft } from '~/api/types';

/** Adding or changing a school, one step at a time. A school that exists starts at the summary. */
const props = defineProps<{ school?: School; draft?: SchoolDraft }>();
useHead({ htmlAttrs: { class: 'has-bar' } });

const route = useRoute();
const path = route.path;
const router = useRouter();
const user = useUser();

const form = ref(schoolForm(props.school ?? props.draft?.form));
const logo = ref<File>();
const logoUrl = ref(props.school?.logo_url ?? props.draft?.logo_url);
/** The documents the server has, to know which ones were removed. */
const saved = ref(props.school?.documents ?? props.draft?.documents ?? []);
const documents = ref(documentRows(saved.value, SCHOOL_DOCUMENTS));
const draftId = ref(props.draft?.uuid);
const documentsUrl = computed(() => (props.school ? `/api/schools/${props.school.uuid}/documents` : draftId.value && `/api/school-drafts/${draftId.value}/documents`));

// The logo to show in the summary
const newLogo = ref('');
watch(logo, (file) => {
  if (!file) return;
  URL.revokeObjectURL(newLogo.value);
  newLogo.value = URL.createObjectURL(file);
});
onBeforeUnmount(() => URL.revokeObjectURL(newLogo.value));

// Which step is open. It is in the address too, so the Back button of the browser goes one step back.
const start = props.school ? REVIEW_STEP : Math.min(Math.max(props.draft?.step ?? 1, 1), REVIEW_STEP);
// The list can open a school at the step where something is missing.
const asked = Number(route.query.step);
const first = props.school && Number.isInteger(asked) && asked >= 1 && asked < REVIEW_STEP ? asked : start;
const step = ref<number>(first);
const reached = ref(props.school ? REVIEW_STEP : start);
/** Steps stay on the page once they were open, so chosen files and pictures stay too. */
const opened = reactive(new Set<number>([first]));
const current = computed(() => SCHOOL_STEPS[step.value - 1]!);
/** Came from the summary to change one thing, so go back there. */
const returning = ref(first !== start);

const show = async (next: number) => {
  opened.add(next);
  step.value = next;
  reached.value = Math.max(reached.value, next);
  if (next === REVIEW_STEP) returning.value = false;
  await nextTick();
  document.getElementById('step-title')?.focus({ preventScroll: true });
  window.scrollTo({ top: 0 });
};
/** The draft is in every address, so a reload opens it again. */
const draftQuery = () => (draftId.value ? shortId(draftId.value) : undefined);
/** Where the page itself went last. Any other step comes from the Back or Forward button. */
let sentTo: number = first;
const go = async (next: number) => {
  sentTo = next;
  // The address first, so a quick press on Back never skips a step.
  await router.push({ query: { ...route.query, step: next, draft: draftQuery() } });
  await show(next);
};
watch(() => route.query.step, (text) => {
  if (route.path !== path) return;
  if ((route.query.draft ?? undefined) !== draftQuery()) void router.replace({ query: { ...route.query, draft: draftQuery() } });
  const next = text === undefined ? start : Number(text);
  if (next !== step.value && Number.isInteger(next) && next >= 1 && next <= reached.value) {
    if (next !== sentTo) {
      errors.value = {};
      message.value = '';
      sentTo = next;
    }
    void show(next);
  }
});
onMounted(() => {
  // After a reload the form starts again, whatever the address says.
  if (route.query.step !== undefined && Number(route.query.step) !== step.value) void router.replace({ query: { ...route.query, step: undefined } });
});

// Checking
const { saving, message, errors, submit } = useForm();
const box = ref<HTMLElement>();
const focusProblem = async () => {
  await nextTick();
  await nextTick();
  const wrong = [...(box.value?.querySelectorAll<HTMLElement>('[aria-invalid=true]') ?? [])].find((field) => field.checkVisibility());
  if (wrong) {
    wrong.focus();
    return;
  }
  // Only the message on top says what went wrong.
  document.getElementById('step-title')?.focus({ preventScroll: true });
  window.scrollTo({ top: 0 });
};
/** Files are only sent at the end, so what is missing in a row is checked here. */
const documentErrors = () => Object.fromEntries(documents.value.flatMap(({ title, type, old, file }, index) => [
  ...(title.trim() ? [] : [[`documents.${index}.title`, type ? 'Enter the name of the document.' : 'Choose a type.']]),
  ...(old || file ? [] : [[`documents.${index}.file`, 'Choose a file.']]),
]));
const check = async () => {
  const { id, fields } = current.value;
  const all: Record<string, unknown> = schoolFields(form.value);
  let isFine = await submit(() => apiRequest(props.school ? `/api/schools/${props.school.uuid}/check` : '/api/schools/check', 'POST', { step: id, ...Object.fromEntries(fields.filter((field) => field in all).map((field) => [field, all[field]])) }));
  const missing = id === 'legal' ? documentErrors() : {};
  if (Object.keys(missing).length) {
    errors.value = { ...errors.value, ...missing };
    isFine = false;
  }
  if (!isFine) await focusProblem();
  return isFine;
};
/** Without checking. */
const open = async (wanted: number) => {
  errors.value = {};
  message.value = '';
  await go(wanted);
};
const next = async () => {
  if (await check()) await go(returning.value ? REVIEW_STEP : step.value + 1);
};
/** A problem is gone once its field changes, so the message on top counts only what is left. */
watch([() => ({ ...form.value, logo: logo.value }) as Record<string, unknown>, () => documents.value.map((row) => ({ ...row }) as Record<string, unknown>)], ([fields, rows], [oldFields, oldRows]) => {
  const left = Object.entries(errors.value).flatMap(([name, text]) => {
    const [field = '', index, part = ''] = name.split('.');
    if (field !== 'documents' || index === undefined) return fields[field] === oldFields[field] ? [[name, text]] : [];
    // Rows are counted, so find where this one is now.
    const old = oldRows[Number(index)];
    const now = rows.findIndex(({ key }) => key === old?.key);
    // The title of a document says "Choose a type" too.
    const isNewKind = part === 'title' && rows[now]?.type !== old?.type;
    return now >= 0 && !isNewKind && rows[now]![part] === old![part] ? [[`documents.${now}.${part}`, text]] : [];
  });
  if (left.map(([name]) => name).join() === Object.keys(errors.value).join()) return;
  errors.value = Object.fromEntries(left);
  if (!left.length) message.value = '';
});
/** One problem is shown at its field, so the message only has to point there. */
const problem = computed(() => {
  const count = Object.keys(errors.value).length;
  if (!count) return message.value;
  return count === 1 ? 'Please check the marked field.' : `Please check the ${count} marked fields.`;
});
/** "Skip for now" is for a step that is still empty. */
const isEmpty = computed(() => {
  const { id, fields } = current.value;
  const all: Record<string, unknown> = form.value;
  return ['facilities', 'legal'].includes(id) && !documents.value.length && fields.every((field) => ['', null, undefined, false].includes(all[field] as string));
});

// Changes that aren't saved
const look = () => JSON.stringify([form.value, documents.value.map(({ key, title, type, expires_on, file }) => [key, title, type, expires_on, !!file]), !!logo.value]);
const before = ref(look());
const isChanged = computed(() => look() !== before.value);
let canLeave = false;
const leavingTo = ref('');
onBeforeRouteLeave((to) => {
  // After being logged out there is nothing to stay for.
  if (canLeave || !isChanged.value || !user.value) return;
  leavingTo.value = to.fullPath;
  return false;
});
const leave = async () => {
  canLeave = true;
  await navigateTo(leavingTo.value);
};
const onClose = (event: BeforeUnloadEvent) => {
  if (isChanged.value && !canLeave) event.preventDefault();
};
onMounted(() => window.addEventListener('beforeunload', onClose));
onBeforeUnmount(() => window.removeEventListener('beforeunload', onClose));

// Saving
const files = (rows: DocumentRow[]) => ({ ...(logo.value && !form.value.uses_enj_logo ? { logo: logo.value } : {}), ...documentData(rows, saved.value) });
const LIST = '/admin/schools';
/** Someone else deleted the draft or made it into a school: what was typed can still be saved, as a new one. */
const isGone = ref(false);
const withDraft = async <T,>(action: () => Promise<T>) => {
  isGone.value = false;
  try {
    return await action();
  } catch (error) {
    if (error instanceof ApiError && error.status === 404 && draftId.value) {
      isGone.value = true;
      draftId.value = undefined;
      logoUrl.value = undefined;
      saved.value = [];
      documents.value = documents.value.filter(({ old }) => !old);
    }
    throw error;
  }
};
const showProblem = async () => {
  if (isGone.value) message.value = 'This draft was deleted, or already made into a school. What you typed is still here. Add its saved files again, then save.';
  const wrong = stepOfErrors(errors.value);
  if (wrong && wrong !== step.value) {
    returning.value = step.value === REVIEW_STEP;
    await go(wrong);
  }
  await focusProblem();
};
const save = async () => {
  // A step that was skipped with half a document in it.
  const missing = documentErrors();
  const isDone = !Object.keys(missing).length && await submit(() => withDraft(() => apiRequest(props.school ? `/api/schools/${props.school.uuid}` : '/api/schools', props.school ? 'PUT' : 'POST', {
    ...schoolFields(form.value), ...files(documents.value), ...(draftId.value ? { draft_uuid: draftId.value } : {}),
  })));
  if (!isDone) {
    if (Object.keys(missing).length) errors.value = missing;
    await showProblem();
    return;
  }
  canLeave = true;
  useToast().success(props.school ? `Saved ${form.value.name}.` : `Added ${form.value.name}.`);
  await navigateTo(LIST);
};
const saveDraft = async () => {
  // Rows without a file stay on the page, but there is nothing to keep yet.
  const ready = documents.value.filter(({ old, file }) => old || file);
  const waiting = documents.value.filter(({ old, file }) => !old && !file);
  let answer: SchoolDraft | undefined;
  const isDone = await submit(() => withDraft(async () => {
    answer = (await apiRequest<{ data: SchoolDraft }>(draftId.value ? `/api/school-drafts/${draftId.value}` : '/api/school-drafts', draftId.value ? 'PUT' : 'POST', { step: step.value, ...form.value, ...files(ready) })).data;
  }));
  if (!isDone || !answer) {
    // The server only counted the rows that were sent.
    errors.value = Object.fromEntries(Object.entries(errors.value).map(([name, text]) => [name.replace(/^documents\.(\d+)/, (_, index) => `documents.${documents.value.indexOf(ready[Number(index)]!)}`), text]));
    await showProblem();
    return false;
  }
  draftId.value = answer.uuid;
  saved.value = answer.documents;
  documents.value = [...documentRows(answer.documents, SCHOOL_DOCUMENTS), ...waiting];
  if (!form.value.uses_enj_logo && logo.value) {
    logoUrl.value = answer.logo_url;
    logo.value = undefined;
  }
  before.value = look();
  useToast().success('Draft saved.', 'You can finish it later from the Schools page.');
  return true;
};
/** Stays here. The address changes, so a reload opens the draft. */
const keepDraft = async () => {
  if (await saveDraft()) await router.replace({ query: { ...route.query, draft: draftQuery() } });
};
const saveAndLeave = async () => {
  const isSaved = await saveDraft();
  // Closing the question while it was saving means staying.
  if (isSaved && leavingTo.value) await leave();
  else leavingTo.value = '';
};
</script>

<template>
  <!-- Fills the page below the top bar, up to its edges. The buttons stay in sight at the bottom. -->
  <div class="-mx-4 -mb-14 flex min-h-[calc(100dvh-5.25rem)] flex-col bg-app-card px-4 pt-5 sm:-mx-7 sm:px-7">
    <h1 class="flex min-h-11 items-center break-words text-2xl font-semibold">{{ school ? `Edit ${school.name}` : 'Add school' }}</h1>
    <div ref="box" class="mt-3 flex flex-1 flex-col">
      <SchoolProgress :step="step" :reached="reached" @open="open" />
      <AppAlert :message="problem" class="mt-6" />

      <form novalidate class="mt-7 flex flex-1 flex-col" @submit.prevent="step === REVIEW_STEP ? save() : next()">
        <!-- Nothing can be typed while it is saving, it would get lost. -->
        <div :inert="saving">
          <SchoolBasics v-if="opened.has(1)" v-show="step === 1" v-model:form="form" v-model:logo="logo" :errors="errors" :logo-url="logoUrl" :new-logo="newLogo" />
          <SchoolLocation v-if="opened.has(2)" v-show="step === 2" v-model:form="form" :errors="errors" />
          <SchoolFacilities v-if="opened.has(3)" v-show="step === 3" v-model:form="form" :errors="errors" />
          <SchoolLegal v-if="opened.has(4)" v-show="step === 4" v-model:form="form" v-model:documents="documents" :errors="errors" :documents-url="documentsUrl" />
          <SchoolReview v-if="step === REVIEW_STEP" :form="form" :documents="documents" :logo-url="newLogo || logoUrl" @edit="(wanted) => { returning = true; void open(wanted); }" />
        </div>

        <div class="-mx-4 mt-auto px-4 pt-8 sm:sticky sm:bottom-0 sm:z-10 sm:-mx-7 sm:px-7">
        <div class="-mx-4 flex flex-wrap-reverse items-center gap-3 border-t border-app-line bg-app-card px-4 py-4 sm:-mx-7 sm:px-7">
          <NuxtLink v-if="step === 1 || (school && step === REVIEW_STEP)" :to="LIST" class="app-button !px-6">Cancel</NuxtLink>
          <p v-if="step === 1" class="text-xs text-app-muted"><span class="text-app-danger" aria-hidden="true">*</span> Required</p>
          <div class="ml-auto flex flex-wrap items-center justify-end gap-3">
            <button v-if="!school" type="button" class="min-h-11 px-3 text-sm font-medium text-app-link underline-offset-4 hover:underline disabled:opacity-60" :disabled="saving" @click="keepDraft">Save draft</button>
            <button v-if="isEmpty && !returning" type="button" class="app-button !px-6" :disabled="saving" @click="open(step + 1)">Skip for now</button>
            <button v-if="step > 1" type="button" class="app-button !px-6" :disabled="saving" @click="open(step - 1)">Previous</button>
            <button type="submit" class="pill-primary disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : step < REVIEW_STEP ? (returning ? 'Back to review' : 'Next') : school ? 'Save changes' : 'Create branch' }}</button>
          </div>
        </div>
        </div>
      </form>
    </div>

    <AppDialog v-if="leavingTo" title="Discard changes?" @close="leavingTo = ''">
      <p class="leading-relaxed text-app-muted">What you changed here isn't saved yet.</p>
      <template #buttons>
        <button type="button" class="app-button mr-auto !px-5" @click="leavingTo = ''">Keep editing</button>
        <button v-if="!school" type="button" class="app-button !px-5" :disabled="saving" @click="saveAndLeave">Save draft</button>
        <button type="button" class="pill bg-danger !px-6 text-white hover:brightness-90" @click="leave">Discard</button>
      </template>
    </AppDialog>
  </div>
</template>
