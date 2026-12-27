<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { Group, ImportResult } from '~/api/types';

/** Makes the accounts of many students from a list. It looks at the file first, and says what would happen before anything is saved. */
const emit = defineEmits<{ close: []; saved: [] }>();

const TEMPLATE = [
  ['first_name', 'middle_name', 'last_name', 'suffix', 'email', 'program', 'year', 'group'],
  ['Juan', 'Santos', 'Dela Cruz', '', 'juan.delacruz@example.com', 'Senior High', '11', 'Grade 11 A'],
];
// The mark at the start tells Excel how letters like ñ are written.
const downloadTemplate = () => saveFile(new Blob([`\ufeff${TEMPLATE.map((row) => row.join(',')).join('\r\n')}\r\n`], { type: 'text/csv' }), 'students-template.csv');

const { schools, hasMany } = useSchools();
const schoolItems = computed(() => schools.value.map((item) => ({ value: item.uuid, label: item.name, detail: item.code })));
const school = ref('');
const file = shallowRef<File>();
const result = ref<ImportResult>();
const isGood = computed(() => !!result.value && !result.value.errors.length);
const { saving, message, errors, submit } = useForm();

const reset = (event: Event) => {
  // Without this, the browser doesn't notice when the same file is chosen again after a correction.
  (event.target as HTMLInputElement).value = '';
  file.value = undefined;
};
const choose = async (event: Event) => {
  const chosen = (event.target as HTMLInputElement).files?.[0];
  // A copy, so what is imported is what was checked, also when the file changes in the meantime.
  if (chosen) file.value = new File([await chosen.arrayBuffer()], chosen.name, { type: chosen.type });
};
const send = (check: boolean) => submit(async () => {
  if (!file.value) throw new ApiError('Choose a file.', { errors: { file: ['Choose a file.'] } });
  result.value = await apiRequest<ImportResult>('/api/students/import', 'POST', { file: file.value, check, ...(hasMany.value ? { school_uuid: school.value } : {}) });
});
watch([file, school], () => {
  result.value = undefined;
  if (file.value && (school.value || !hasMany.value)) void send(true);
});

/** Where to go on after saving: the new group, or everyone without a class. */
const enrollLink = ref('');
const save = async () => {
  if (!isGood.value) return void send(true);
  if (!(await send(false)) || !result.value?.saved) return;
  const [name, ...others] = result.value.new_groups;
  let group: Group | undefined;
  if (name && !others.length) {
    const groups = await loadData<Group[]>('/api/groups').catch(() => []);
    group = groups.find((item) => item.name === name && (!school.value || item.school?.uuid === school.value));
  }
  enrollLink.value = `/admin/enrollment/classes?${new URLSearchParams({ ...(group ? { group: group.uuid } : { without: '1' }), ...(school.value ? { school: school.value } : {}) })}`;
  emit('saved');
};
const button = computed(() => (isGood.value ? `Import ${counted(result.value!.rows, 'student', 'students')}` : 'Check the list'));
</script>

<template>
  <AppDialog v-if="result?.saved" title="The list is imported" @close="$emit('close')">
    <p class="text-pretty leading-relaxed">{{ counted(result.added, 'student', 'students') }} got an account.<template v-if="result.existing"> {{ counted(result.existing, 'student', 'students') }} had one already.</template></p>
    <p class="mt-2 text-pretty leading-relaxed text-app-muted">They see their courses once they are in a class.</p>
    <template #buttons>
      <button type="button" class="app-button !px-6" @click="$emit('close')">Close</button>
      <NuxtLink v-if="enrollLink" :to="enrollLink" class="pill-primary">Put them in classes</NuxtLink>
    </template>
  </AppDialog>

  <AppForm v-else title="Import a list of students" :button="button" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <div class="space-y-3 text-pretty text-sm leading-relaxed sm:col-span-full">
      <p>Put one student on each line of the template, in Excel or Google Sheets, and save it as a CSV file. Replace the example line.</p>
      <p class="text-app-muted">The program is Senior High, College or Tech-voc. Senior High needs year 11 or 12 and College year 1 to 5. Middle name, suffix and group can stay empty. Student numbers are made automatically. A group that doesn't exist yet is added.</p>
      <button type="button" class="app-button" @click="downloadTemplate">Download the template</button>
    </div>
    <AppCombobox v-if="hasMany" v-model="school" label="School" required placeholder="Choose a school" :items="schoolItems" :search="schoolItems.length > 8" :disabled="saving" :error="errors.school_uuid" />
    <AppField label="List of students" required hint="A CSV file. Nothing is saved until you import it." :error="errors.file" :class="hasMany ? '' : 'sm:col-span-full'">
      <input type="file" accept=".csv,text/csv" required class="app-file mt-1.5 w-full" :disabled="saving" @click="reset" @change="choose" />
    </AppField>

    <div role="status" class="sm:col-span-full">
      <template v-if="result && isGood">
        <h3 class="font-semibold">This list is ready to import</h3>
        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
          <li>{{ counted(result.added, 'new student gets', 'new students get') }} an account.</li>
          <li v-if="result.existing">{{ counted(result.existing, 'student has', 'students have') }} an account already. They are only added to the group in the list.</li>
          <li v-if="result.new_groups.length" class="break-words">{{ result.new_groups.length === 1 ? 'New group' : 'New groups' }}: {{ result.new_groups.join(', ') }}.</li>
        </ul>
      </template>
      <template v-else-if="result">
        <h3 class="font-semibold">{{ counted(result.errors.length, 'problem', 'problems') }} in this list</h3>
        <p class="mt-1 text-sm text-app-muted">Nothing is saved. Correct your file, then choose it again.</p>
      </template>
    </div>
    <div v-if="result?.errors.length" tabindex="0" role="region" aria-label="Problems in the list" class="max-h-72 overflow-y-auto rounded-lg border-[1.5px] border-app-line sm:col-span-full">
      <table class="w-full text-left text-sm">
        <thead class="sticky top-0 bg-app-raised text-xs"><tr class="[&>th]:px-4 [&>th]:py-2.5 [&>th]:font-semibold"><th scope="col" class="w-20">Line</th><th scope="col">What is wrong</th></tr></thead>
        <tbody class="divide-y divide-app-line"><tr v-for="(problem, index) in result.errors" :key="index" class="align-top [&>td]:px-4 [&>td]:py-2.5"><td class="tabular-nums">{{ problem.line }}</td><td class="break-words">{{ problem.message }}</td></tr></tbody>
      </table>
    </div>
  </AppForm>
</template>
