<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { TermEnrollment } from '~/api/types';

/** The documents of an enrollment: what is required has a row already, as a file or "To follow". It saves itself, in the form and on the page of the enrollment. */
const props = defineProps<{ enrollment: TermEnrollment; errors: Record<string, string> }>();

const url = computed(() => `/api/term-enrollments/${props.enrollment.uuid}/documents`);
const id = useId();
const root = ref<HTMLElement>();
const today = useToday();

/** What the server has, to know what changed and which files go away. */
const saved = shallowRef(props.enrollment);
const rows = ref<PaperRow[]>(paperRows(props.enrollment));
const look = () => JSON.stringify(rows.value.map(({ key, title, file, isRemoved, follows, due_on }) => [key, title, file && [file.name, file.size, file.lastModified], isRemoved, follows, follows && due_on]));
const before = ref(look());
const isChanged = computed(() => look() !== before.value);

const fill = (enrollment: TermEnrollment, unsaved: PaperRow[] = []) => {
  saved.value = enrollment;
  rows.value = paperRows(enrollment);
  before.value = look();
  if (unsaved.length) rows.value = movePapers(rows.value, unsaved);
};
// Another type of student needs other documents.
watch(() => JSON.stringify([props.enrollment.uuid, props.enrollment.required_documents, props.enrollment.documents, props.enrollment.to_follow]), () => {
  fill(props.enrollment, saved.value.uuid === props.enrollment.uuid && isChanged.value ? [...rows.value] : []);
});

/** A copy, because a problem is gone once its row changes. */
const problems = ref<Record<string, string>>({});
watch(() => props.errors, (errors) => {
  problems.value = { ...errors };
}, { deep: true, immediate: true });
const problemOf = (row: PaperRow) => {
  const { title, file, due_on } = problemsOfPaper(problems.value, row.key);
  // The name of a required one can't be changed, so it has no field for its problem.
  return { title, due_on, file: file || (row.isRequired ? title : '') };
};
const forget = (row: PaperRow) => {
  problems.value = Object.fromEntries(Object.entries(problems.value).filter(([name]) => !name.startsWith(`rows.${row.key}.`)));
};

/** Asks before closing a form, like typing does. */
const changed = () => root.value?.dispatchEvent(new Event('input', { bubbles: true }));
/** The field or button for the file of a row. It is another one once there is a file. */
const focusFile = async (row: PaperRow) => {
  await nextTick();
  root.value?.querySelectorAll('[data-row]')[rows.value.findIndex(({ key }) => key === row.key)]?.querySelector<HTMLElement>('[data-file]')?.focus();
};

const setFile = async (row: PaperRow, event: Event) => {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  // So the same file can be chosen again after a correction.
  input.value = '';
  if (!file) return;
  row.file = file;
  if (!row.title.trim()) row.title = file.name.replace(/\.\w+$/, '').slice(0, 100);
  forget(row);
  await focusFile(row);
};
const picker = ref<HTMLInputElement>();
let replacing = '';
const replace = (row: PaperRow) => {
  replacing = row.key;
  picker.value?.click();
};
const replaceFile = (event: Event) => {
  const row = rows.value.find(({ key }) => key === replacing);
  if (row) void setFile(row, event);
};
/** Back to the file that is saved, or to none. */
const clear = async (row: PaperRow) => {
  if (row.file) row.file = undefined;
  else row.isRemoved = true;
  forget(row);
  changed();
  await focusFile(row);
};
const putBack = async (row: PaperRow) => {
  row.isRemoved = false;
  forget(row);
  changed();
  await focusFile(row);
};
const add = async () => {
  rows.value.push({ key: newKey(), title: '', isRequired: false, isRemoved: false, canFollow: false, follows: false, due_on: '' });
  changed();
  await nextTick();
  root.value?.querySelector<HTMLElement>('li:last-child input')?.focus();
};
const remove = async (row: PaperRow) => {
  rows.value = rows.value.filter(({ key }) => key !== row.key);
  changed();
  await nextTick();
  root.value?.querySelector<HTMLElement>(':scope > button')?.focus();
};

const { saving: downloading, message, submit } = useForm();
const download = ({ id: file, name }: { id: string; name: string }) => submit(async () => saveFile(await fetchFrom(`${url.value}/${file}`), name));

const saving = ref(false);
const save = async () => {
  const missing: Record<string, string> = paperProblems(rows.value, saved.value, today.value);
  if (!Object.keys(missing).length && isTooBigTogether(rows.value)) missing.documents = TOO_BIG_TOGETHER;
  const [first] = Object.values(missing);
  if (first) throw new ApiError(first, { errors: Object.fromEntries(Object.entries(missing).map(([name, text]) => [name, [text]])) });

  const { fields, keys } = paperData(rows.value, saved.value);
  saving.value = true;
  try {
    const { data } = await apiRequest<{ data: TermEnrollment }>(url.value, 'PUT', fields);
    fill(data);
    return data;
  } catch (error) {
    if (!(error instanceof ApiError)) throw error;
    throw new ApiError(error.message, { status: error.status, data: error.data, cancelled: error.cancelled, errors: paperErrors(error.errors, keys) });
  } finally {
    saving.value = false;
  }
};
defineExpose({ save, isChanged });
</script>

<template>
  <!-- Nothing can be changed while it is saving, it would get lost. -->
  <div ref="root" :inert="saving" class="min-w-0">
    <p class="text-sm text-app-muted">{{ PAPER_HINT }}</p>
    <AppAlert :message="message" class="mt-3" />
    <ul v-if="rows.length" class="mt-4 divide-y divide-app-line border-y border-app-line">
      <li v-for="(row, index) in rows" :key="row.key" data-row class="flex items-start gap-2 py-5">
        <div role="group" :aria-label="row.title || 'Other document'" class="grid min-w-0 flex-1 gap-x-8 gap-y-2 lg:grid-cols-[18rem_minmax(0,1fr)]">
          <p v-if="row.isRequired" class="break-words text-sm font-semibold lg:pt-3">{{ row.title }}<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span></p>
          <AppInput v-else v-model="row.title" label="Name of the document" required :maxlength="100" autocomplete="off" :error="problemOf(row).title" />

          <div class="min-w-0" :class="row.isRequired ? '' : 'lg:pt-6'">
            <div v-if="hasPaper(row)" class="flex flex-wrap items-center gap-x-3 gap-y-1">
              <p v-if="row.file" class="flex min-h-11 min-w-0 items-center gap-2 text-sm font-medium"><AppIcon name="file" class="!size-4" /><span class="min-w-0 break-words [overflow-wrap:anywhere]">{{ row.file.name }}</span><span class="shrink-0 font-normal text-app-muted">{{ fileSize(row.file.size) }}</span></p>
              <button v-else-if="row.old" type="button" class="flex min-h-11 min-w-0 items-center gap-2 text-left text-sm font-medium text-app-link underline-offset-4 hover:underline disabled:opacity-60" :disabled="downloading" :aria-label="`Download ${row.old.name}`" @click="download(row.old)">
                <AppIcon name="file" class="!size-4" /><span class="min-w-0 break-words [overflow-wrap:anywhere]">{{ row.old.name }}</span><span class="shrink-0 font-normal text-app-muted">{{ fileSize(row.old.size_bytes) }}</span>
              </button>
              <span class="flex flex-wrap gap-2">
                <button type="button" data-file class="app-button" :class="problemOf(row).file ? '!border-app-danger' : ''" :aria-label="`Replace the file of ${row.title || 'this document'}`" :aria-invalid="!!problemOf(row).file" :aria-describedby="problemOf(row).file ? `${id}-${index}` : undefined" @click="replace(row)">Replace</button>
                <button v-if="row.file && row.old && !row.isRemoved" type="button" class="app-button" :aria-label="`Undo, keep ${row.old.name}`" @click="clear(row)">Undo</button>
                <button v-else-if="row.canFollow" type="button" class="app-button" :aria-label="`Remove the file of ${row.title}`" @click="clear(row)">Remove</button>
              </span>
            </div>
            <input v-else type="file" data-file :accept="PAPER_ACCEPT" class="app-file block w-full" :aria-label="`File of ${row.title || 'this document'}`" :aria-required="!row.follows" :aria-invalid="!!problemOf(row).file" :aria-describedby="problemOf(row).file ? `${id}-${index}` : undefined" @change="setFile(row, $event)" />
            <p v-if="problemOf(row).file" :id="`${id}-${index}`" class="mt-1.5 text-xs text-app-danger">{{ problemOf(row).file }}</p>
            <button v-if="row.old && row.isRemoved && !row.file" type="button" class="min-h-11 text-left text-sm font-medium text-app-link underline underline-offset-4 [overflow-wrap:anywhere]" @click="putBack(row)">Put back {{ row.old.name }}</button>

            <div v-if="row.canFollow && !hasPaper(row)" class="mt-1 flex flex-wrap items-start gap-x-6">
              <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm" :class="row.follows ? 'sm:mt-6' : ''"><input v-model="row.follows" type="checkbox" class="app-check" @change="forget(row)" />To follow</label>
              <AppInput v-if="row.follows" v-model="row.due_on" label="Due date" type="date" required :min="today" :error="problemOf(row).due_on" class="w-full sm:w-48" />
            </div>
          </div>
        </div>
        <button v-if="!row.isRequired" type="button" class="app-icon-button mt-6 shrink-0" :aria-label="`Remove ${row.title || 'this document'}`" @click="remove(row)"><AppIcon name="trash" class="!size-4" /></button>
      </li>
    </ul>
    <button v-if="rows.length < PAPER_LIMIT" type="button" class="app-button mt-4 gap-2" @click="add"><AppIcon name="plus" class="!size-4" />Add document</button>
    <input ref="picker" type="file" hidden :accept="PAPER_ACCEPT" @change="replaceFile" />
  </div>
</template>
