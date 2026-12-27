<script setup lang="ts">
/** The TESDA certificates of a teacher. Rows work like in AppDocuments. */
const rows = defineModel<CertificateRow[]>({ required: true });
const props = defineProps<{ errors: Record<string, string> }>();

const TYPES = [{ value: 'NTTC' as const, label: 'NTTC', detail: 'National TVET Trainer Certificate' }, { value: 'NC' as const, label: 'NC', detail: 'National Certificate' }];
const id = useId();
const root = ref<HTMLElement>();

/** The API counts the rows, so keep each error with its own row when one is removed. */
const problems = ref<Record<string, Record<string, string | undefined>>>({});
watch(() => props.errors, (errors) => {
  problems.value = Object.fromEntries(rows.value.map(({ key }, index) => [key, Object.fromEntries(['type', 'title', 'number', 'expires_on'].map((part) => [part, errors[`certificates.${index}.${part}`]]))]));
}, { deep: true, immediate: true });

const add = async () => {
  rows.value.push({ key: newKey(), type: '', title: '', number: '', expires_on: '' });
  await nextTick();
  root.value?.querySelector<HTMLElement>('li:last-child [role=combobox]')?.focus();
};
const remove = async (row: CertificateRow) => {
  rows.value = rows.value.filter(({ key }) => key !== row.key);
  await nextTick();
  root.value?.querySelector<HTMLElement>(':scope > button')?.focus();
};
</script>

<template>
  <div ref="root" role="group" :aria-labelledby="id" class="min-w-0">
    <h3 :id="id" class="text-[0.8125rem] font-semibold">Certificates</h3>
    <AppAlert :message="errors.certificates ?? ''" class="mt-3" />
    <ul v-if="rows.length" class="mt-4 divide-y divide-app-line border-y border-app-line">
      <li v-for="row in rows" :key="row.key" class="flex items-start gap-2 py-4">
        <div class="grid min-w-0 flex-1 gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-[10rem_minmax(0,1.4fr)_minmax(0,1fr)_12rem]">
          <AppCombobox v-model="row.type" label="Type" required :items="TYPES" placeholder="Choose a type" :error="problems[row.key]?.type" />
          <AppInput v-model="row.title" label="Qualification" required :maxlength="100" autocomplete="off" placeholder="Cookery NC II" :error="problems[row.key]?.title" />
          <AppInput v-model="row.number" label="Certificate number" required :maxlength="50" autocomplete="off" :error="problems[row.key]?.number" />
          <AppInput v-model="row.expires_on" label="Expiry date" type="date" :error="problems[row.key]?.expires_on" />
        </div>
        <button type="button" class="app-icon-button mt-6 shrink-0" :aria-label="`Remove ${row.title || 'this certificate'}`" @click="remove(row)"><AppIcon name="trash" class="!size-4" /></button>
      </li>
    </ul>
    <button v-if="rows.length < 20" type="button" class="app-button mt-4 gap-2" @click="add"><AppIcon name="plus" class="!size-4" />Add certificate</button>
  </div>
</template>
