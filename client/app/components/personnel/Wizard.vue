<script setup lang="ts">
import type { PasswordLink, Program, Role, User } from '~/api/types';

/** Adding or changing an employee, one step at a time like a school. Someone who exists starts at the summary. */
const props = defineProps<{ person?: User; /** For a new one: the account type to start with. */ role?: Role }>();
useHead({ htmlAttrs: { class: 'has-bar' } });

const route = useRoute();
const path = route.path;
const router = useRouter();
const me = useUser();
const isMe = !!props.person && props.person.uuid === me.value?.uuid;
const roles = personnelRolesFor(me.value?.role);

type Row = Record<string, unknown>;
const form = ref(personnelForm(props.person, roles.find(({ value }) => value === props.role)?.value ?? roles[0]!.value));
const photo = ref<File>();
const certificates = ref(certificateRows(props.person?.certificates));
const documents = ref(documentRows(props.person?.documents, PERSONNEL_DOCUMENTS));
const steps = computed(() => personnelSteps(form.value.role));
const title = props.person ? `Edit ${props.person.name}` : roles.length > 1 ? 'Add employee' : `Add ${roles[0]!.label.toLowerCase()}`;

// The photo to show on the ID and in the summary
const newPhoto = ref('');
watch(photo, (file) => {
  if (!file) return;
  URL.revokeObjectURL(newPhoto.value);
  newPhoto.value = URL.createObjectURL(file);
});
onBeforeUnmount(() => URL.revokeObjectURL(newPhoto.value));
const photoUrl = computed(() => newPhoto.value || props.person?.photo_url || null);

// Schools and programs
const { schools, data: loadedSchools } = useSchools();
/** With just one to choose from, that is the one. For a new one it can also be the school the list was showing. */
const askedSchool = props.person ? '' : String(route.query.school ?? '');
const firstSchool = computed(() => (!props.person?.schools?.length ? schools.value.find(({ uuid }) => schools.value.length === 1 || uuid === askedSchool)?.uuid ?? '' : ''));
// Once the page is there: the server draws it before the list has arrived.
onMounted(() => watch(firstSchool, (uuid) => {
  if (uuid && !form.value.school_uuids.length) form.value.school_uuids = [uuid];
}, { immediate: true }));
const branches = computed(() => {
  const known = [...schools.value, ...(props.person?.schools ?? []).filter(({ uuid }) => !schools.value.some((school) => school.uuid === uuid))];
  return needsSchool(form.value.role) ? known.filter(({ uuid }) => form.value.school_uuids.includes(uuid)) : [];
});
const { data: programs } = useApi<Program[]>('/api/programs');
const programNames = computed(() => form.value.program_uuids.flatMap((uuid) => [...(programs.value ?? []), ...(props.person?.programs ?? [])].find((program) => program.uuid === uuid)?.name ?? []));

const card = computed<PersonnelCard>(() => {
  const { role, first_name, last_name, suffix, position } = form.value;
  return {
    name: [first_name, last_name, suffix].map((text) => text.trim()).filter(Boolean).join(' '),
    photo_url: photoUrl.value,
    role,
    position: role === 'teacher' ? null : position.trim() || null,
    employee_number: props.person?.employee_number ?? null,
    schools: branches.value.map(({ uuid, name, code }) => ({ uuid, name, code })),
  };
});

/** Without the files. Schools that someone else takes care of stay as they are on the server. */
const fields = () => {
  const { school_uuids, ...rest } = personnelFields({
    ...form.value,
    school_uuids: form.value.school_uuids.filter((uuid) => schools.value.some((school) => school.uuid === uuid)),
  }, certificates.value, props.person);
  // Without the list it isn't known which ones those are, and then nothing changes.
  return (props.person && !loadedSchools.value ? rest : { ...rest, school_uuids }) as Row;
};

// Which step is open. It is in the address too, so the Back button of the browser goes one step back.
const start = props.person ? PERSONNEL_REVIEW_STEP : 1;
// Their page can open the form at one of the steps.
const asked = Number(route.query.step);
const first = props.person && Number.isInteger(asked) && asked >= 1 && asked < PERSONNEL_REVIEW_STEP ? asked : start;
const step = ref<number>(first);
const reached = ref<number>(start);
/** Steps stay on the page once they were open, so chosen files and pictures stay too. */
const opened = reactive(new Set<number>([first]));
const current = computed(() => PERSONNEL_STEPS[step.value - 1]!);
/** Came from the summary to change one thing, so go back there. */
const returning = ref(first !== start);

const show = async (next: number) => {
  opened.add(next);
  step.value = next;
  reached.value = Math.max(reached.value, next);
  if (next === PERSONNEL_REVIEW_STEP) returning.value = false;
  await nextTick();
  document.getElementById('step-title')?.focus({ preventScroll: true });
  window.scrollTo({ top: 0 });
};
/** Where the page itself went last. Any other step comes from the Back or Forward button. */
let sentTo: number = first;
const go = async (next: number) => {
  sentTo = next;
  // The address first, so a quick press on Back never skips a step.
  await router.push({ query: { ...route.query, step: next } });
  await show(next);
};
watch(() => route.query.step, (text) => {
  if (route.path !== path) return;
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
/** Whether the problem can be seen at a field. If not, the message on top has to say it. */
const isMarked = ref(true);
const focusProblem = async () => {
  await nextTick();
  await nextTick();
  const wrong = [...(box.value?.querySelectorAll<HTMLElement>('[aria-invalid=true]') ?? [])].find((field) => field.checkVisibility());
  isMarked.value = !!wrong;
  if (wrong) {
    wrong.focus();
    return;
  }
  document.getElementById('step-title')?.focus({ preventScroll: true });
  window.scrollTo({ top: 0 });
};
/** Files are only sent at the end, so what is missing in a row is checked here. */
const documentErrors = () => Object.fromEntries(documents.value.flatMap(({ title: name, type, old, file }, index) => [
  ...(name.trim() ? [] : [[`documents.${index}.title`, type ? 'Enter the name of the document.' : 'Choose a type.']]),
  ...(old || file ? [] : [[`documents.${index}.file`, 'Choose a file.']]),
]));
const check = async () => {
  const { id, fields: names } = current.value;
  const all = fields();
  // What the server asks depends on the account type.
  let isFine = await submit(() => apiRequest(props.person ? `/api/users/${props.person.uuid}/check` : '/api/users/check', 'POST', {
    step: id, role: form.value.role, ...Object.fromEntries(names.filter((name) => name in all).map((name) => [name, all[name]])),
  }));
  const missing = id === 'qualifications' ? documentErrors() : {};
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
  if (await check()) await go(returning.value ? PERSONNEL_REVIEW_STEP : step.value + 1);
};

/** Its fields by the names their errors have. */
const partsOf = (address: 'current_address' | 'permanent_address') => Object.fromEntries(Object.entries(form.value[address]).map(([part, text]) => [`${address}.${part}`, text]));
const copies = (rows: object[]) => rows.map((row) => ({ ...row }) as Row);
/** A problem is gone once its field changes, so the message on top counts only what is left. */
watch(() => ({
  fields: { ...form.value, photo: photo.value, ...partsOf('current_address'), ...partsOf('permanent_address') } as Row,
  lists: { documents: copies(documents.value), certificates: copies(certificates.value) } as Record<string, Row[]>,
}), (now, before) => {
  const left = Object.entries(errors.value).flatMap(([name, text]) => {
    const [field = '', index, part = ''] = name.split('.');
    const rows = now.lists[field];
    const oldRows = before.lists[field];
    if (!rows || !oldRows) {
      const key = name in now.fields ? name : field;
      return now.fields[key] === before.fields[key] && (field !== 'permanent_address' || !now.fields.same_address) ? [[name, text]] : [];
    }
    if (index === undefined) return rows.length === oldRows.length ? [[name, text]] : [];
    // Rows are counted, so find where this one is now.
    const old = oldRows[Number(index)];
    const place = rows.findIndex(({ key }) => key === old?.key);
    // The title of a document says "Choose a type" too.
    const isNewKind = field === 'documents' && part === 'title' && rows[place]?.type !== old?.type;
    return place >= 0 && !isNewKind && rows[place]![part] === old![part] ? [[`${field}.${place}.${part}`, text]] : [];
  });
  if (left.map(([name]) => name).join() === Object.keys(errors.value).join()) return;
  errors.value = Object.fromEntries(left);
  if (!left.length) message.value = '';
});
/** One problem is shown at its field, so the message only has to point there. */
const problem = computed(() => {
  const count = Object.keys(errors.value).length;
  if (!count || !isMarked.value) return message.value;
  return count === 1 ? 'Please check the marked field.' : `Please check the ${count} marked fields.`;
});
/** "Skip for now" is for a step that is still empty. */
const isEmpty = computed(() => {
  const { role, education, specialization } = form.value;
  return current.value.id === 'qualifications' && !documents.value.length && (role !== 'teacher' || (!certificates.value.length && !education && !specialization));
});

// Changes that aren't saved. The first school was chosen by the page itself.
const { leavingTo, leave } = useLeaving(() => [
  { ...form.value, school_uuids: form.value.school_uuids.filter((uuid) => uuid !== firstSchool.value) },
  certificates.value,
  documents.value.map(({ key, title: name, type, expires_on, file }) => [key, name, type, expires_on, !!file]),
  photo.value && newPhoto.value,
]);

// Saving
const listPath = (role: Role) => (roles.length > 1 ? `/admin/personnel?role=${role}` : '/admin/personnel');
const cancelTo = props.person ? personnelPath(props.person.uuid) : listPath(form.value.role);
const passwordLinks = useState<Record<string, PasswordLink>>('password-links', () => ({}));
const showProblem = async () => {
  const wrong = stepOfPersonnelErrors(errors.value);
  if (wrong && wrong !== step.value) {
    returning.value = step.value === PERSONNEL_REVIEW_STEP;
    await go(wrong);
  }
  await focusProblem();
};
const save = async () => {
  // A step that was skipped with half a document in it.
  const missing = documentErrors();
  let answer: { data: User; password_link?: PasswordLink } | undefined;
  const isDone = !Object.keys(missing).length && await submit(async () => {
    answer = await apiRequest(props.person ? `/api/users/${props.person.uuid}` : '/api/users', props.person ? 'PUT' : 'POST', {
      ...fields(), ...(photo.value ? { photo: photo.value } : {}), ...documentData(documents.value, props.person?.documents),
    });
  });
  if (!isDone || !answer) {
    if (Object.keys(missing).length) errors.value = missing;
    await showProblem();
    return;
  }
  const { data: saved, password_link: link } = answer;
  if (link) passwordLinks.value = { ...passwordLinks.value, [saved.uuid]: link };
  if (isMe) me.value = { ...me.value, ...saved };
  useToast().success(props.person ? `Saved ${saved.name}.` : `Added ${saved.name}.`);
  // They may have left the last school that this person looks after.
  const isStillMine = me.value?.role === 'super_admin' || saved.schools?.some(({ uuid }) => schools.value.some((school) => school.uuid === uuid));
  await leave(isStillMine ? personnelPath(saved.uuid) : listPath(saved.role));
};
</script>

<template>
  <!-- Fills the page below the top bar, up to its edges. The buttons stay in sight at the bottom. -->
  <div class="-mx-4 -mb-14 flex min-h-[calc(100dvh-5.25rem)] flex-col bg-app-card px-4 pt-5 sm:-mx-7 sm:px-7">
    <h1 class="flex min-h-11 items-center break-words text-2xl font-semibold">{{ title }}</h1>
    <div ref="box" class="mt-3 flex flex-1 flex-col">
      <SchoolProgress :steps="steps" :step="step" :reached="reached" @open="open" />
      <AppAlert :message="problem" class="mt-6" />

      <form novalidate class="mt-7 flex flex-1 flex-col" @submit.prevent="step === PERSONNEL_REVIEW_STEP ? save() : next()">
        <!-- Nothing can be typed while it is saving, it would get lost. -->
        <div :inert="saving">
          <PersonnelAccount v-if="opened.has(1)" v-show="step === 1" v-model:form="form" v-model:photo="photo" :errors="errors" :roles="roles" :person="person" :is-me="isMe" :card="card" />
          <PersonnelContact v-if="opened.has(2)" v-show="step === 2" v-model:form="form" :errors="errors" />
          <PersonnelWork v-if="opened.has(3)" v-show="step === 3" v-model:form="form" :errors="errors" :person="person" />
          <PersonnelQualifications v-if="opened.has(4)" v-show="step === 4" v-model:form="form" v-model:certificates="certificates" v-model:documents="documents" :errors="errors" :documents-url="person && `/api/users/${person.uuid}/documents`" />
          <PersonnelReview v-if="step === PERSONNEL_REVIEW_STEP" :form="form" :certificates="certificates" :documents="documents" :person="person" :photo-url="photoUrl" :branches="branches.map(({ name }) => name)" :programs="programNames" @edit="(wanted) => { returning = true; void open(wanted); }" />
        </div>

        <div class="-mx-4 mt-auto px-4 pt-8 sm:sticky sm:bottom-0 sm:z-10 sm:-mx-7 sm:px-7">
          <div class="-mx-4 flex flex-wrap-reverse items-center gap-3 border-t border-app-line bg-app-card px-4 py-4 sm:-mx-7 sm:px-7">
            <NuxtLink v-if="step === 1 || (person && step === PERSONNEL_REVIEW_STEP)" :to="cancelTo" class="app-button !px-6">Cancel</NuxtLink>
            <p v-if="step === 1" class="text-xs text-app-muted"><span class="text-app-danger" aria-hidden="true">*</span> Required</p>
            <div class="ml-auto flex flex-wrap items-center justify-end gap-3">
              <button v-if="isEmpty && !returning" type="button" class="app-button !px-6" :disabled="saving" @click="open(step + 1)">Skip for now</button>
              <button v-if="step > 1" type="button" class="app-button !px-6" :disabled="saving" @click="open(step - 1)">Previous</button>
              <button type="submit" class="pill-primary disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : step < PERSONNEL_REVIEW_STEP ? (returning ? 'Back to review' : 'Next') : person ? 'Save changes' : 'Create account' }}</button>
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
