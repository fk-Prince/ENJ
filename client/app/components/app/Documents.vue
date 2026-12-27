<script setup lang="ts">
import type { TitledDocument } from '~/api/types';

/** The documents in a form: each has a title and a file. Changes are sent with the rest of the form, see documentData(). */
const rows = defineModel<DocumentRow[]>({ required: true });
const props = defineProps<{ /** Where to download them, like /api/schools/1/documents. */ url?: string; errors: Record<string, string>; /** To choose from instead of typing a title. Those also have the day they expire. */ types?: string[]; /** Who can open them. */ openedBy?: string }>();

const id = useId();
const root = ref<HTMLElement>();
const { saving, message, submit } = useForm();
const download = (item: TitledDocument) => submit(async () => saveFile(await fetchFrom(`${props.url}/${item.id}`), item.name));

/** The API counts the rows, so keep each error with its own row when one is removed. */
const problems = ref<Record<string, { title?: string; file?: string; expires_on?: string }>>({});
watch(() => props.errors, (errors) => {
  problems.value = Object.fromEntries(rows.value.map(({ key }, index) => [key, { title: errors[`documents.${index}.title`], file: errors[`documents.${index}.file`], expires_on: errors[`documents.${index}.expires_on`] }]));
}, { deep: true, immediate: true });

/** Asks before closing the form, like typing does. */
const changed = () => root.value?.dispatchEvent(new Event('input', { bubbles: true }));
const add = async () => {
  rows.value.push({ key: newKey(), title: '', ...(props.types ? { type: '', expires_on: '' } : {}) });
  changed();
  await nextTick();
  root.value?.querySelector<HTMLElement>('li:last-child :is(input, [role=combobox])')?.focus();
};
const setType = (row: DocumentRow, type: string) => {
  row.type = type;
  row.title = type === OTHER_DOCUMENT ? '' : type;
};
const remove = async (row: DocumentRow) => {
  rows.value = rows.value.filter((item) => item.key !== row.key);
  changed();
  await nextTick();
  root.value?.querySelector<HTMLElement>(':scope > button')?.focus();
};
const choose = (row: DocumentRow, event: Event) => {
  row.file = (event.target as HTMLInputElement).files?.[0];
  if (row.file) delete problems.value[row.key]?.file;
  if (!row.title && row.file && (!props.types || row.type === OTHER_DOCUMENT)) row.title = row.file.name.replace(/\.\w+$/, '').slice(0, 100);
};
</script>

<template>
  <div ref="root" role="group" :aria-labelledby="id" class="min-w-0">
    <h3 :id="id" class="text-[0.8125rem] font-semibold">Documents</h3>
    <p class="mt-0.5 text-xs text-app-muted">PDF, Word, Excel, JPG, PNG or WebP. Only {{ openedBy ?? (types ? 'administrators' : 'admins') }} can open them.</p>
    <AppAlert :message="errors.documents || message" class="mt-3" />
    <ul v-if="rows.length" class="mt-4 divide-y divide-app-line border-y border-app-line">
      <li v-for="row in rows" :key="row.key" class="space-y-3 py-4">
        <div v-if="types" class="flex items-start gap-2">
          <div class="grid min-w-0 flex-1 gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
            <AppCombobox :model-value="row.type ?? ''" label="Type" required search :items="[...types, OTHER_DOCUMENT].map((type) => ({ value: type, label: type }))" placeholder="Choose a type" :error="row.type ? '' : problems[row.key]?.title" @update:model-value="setType(row, $event)" />
            <AppInput v-model="row.expires_on!" label="Expiry date" type="date" :error="problems[row.key]?.expires_on" />
            <AppInput v-if="row.type === OTHER_DOCUMENT" v-model="row.title" label="Name of the document" required :maxlength="100" autocomplete="off" :error="problems[row.key]?.title" />
          </div>
          <button type="button" class="app-icon-button mt-6 shrink-0" :aria-label="`Remove ${row.title || 'this document'}`" @click="remove(row)"><AppIcon name="trash" class="!size-4" /></button>
        </div>
        <div v-else class="flex items-start gap-2">
          <AppInput v-model="row.title" label="Title" required :maxlength="100" autocomplete="off" placeholder="Business permit" :error="problems[row.key]?.title" class="min-w-0 flex-1" />
          <button type="button" class="app-icon-button mt-5 shrink-0" :aria-label="`Remove ${row.title || 'this document'}`" @click="remove(row)"><AppIcon name="trash" class="!size-4" /></button>
        </div>
        <button v-if="row.old" type="button" class="flex min-h-11 max-w-full items-center gap-2 text-left text-sm font-medium text-app-link underline-offset-4 hover:underline disabled:opacity-60" :disabled="saving" @click="download(row.old)">
          <AppIcon name="file" class="!size-4" /><span class="min-w-0 break-words">{{ row.old.name }}</span><span class="shrink-0 font-normal text-app-muted">{{ fileSize(row.old.size_bytes) }}</span>
        </button>
        <AppField v-else label="File" required :error="problems[row.key]?.file">
          <input type="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp" class="app-file mt-1.5 w-full" @change="choose(row, $event)" />
        </AppField>
      </li>
    </ul>
    <button v-if="rows.length < 20" type="button" class="app-button mt-4 gap-2" @click="add"><AppIcon name="plus" class="!size-4" />Add document</button>
  </div>
</template>
