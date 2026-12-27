<script setup lang="ts">
import type { ClassGrades, CourseClass, GradePeriod } from '~/api/types';

/** The grade of each student for every period. The teacher enters them, and students see them in the portal. */
const props = defineProps<{ item: CourseClass }>();
const url = `/api/classes/${props.item.uuid}/grades`;
const { data, error, refresh } = useApi<ClassGrades>(url);

type Cell = `${string} ${GradePeriod}`;
const saved = (student: ClassGrades['students'][number], period: GradePeriod) => String(student.grades[period] ?? '');
/** Only what was typed since the last time it was saved. */
const typed = ref<Record<Cell, string>>({});
const cells = computed(() => (data.value?.students ?? []).flatMap((student) => (data.value?.periods ?? []).map(({ value }) => ({ key: `${student.uuid} ${value}` as Cell, student, period: value }))));
const changed = computed(() => cells.value.filter(({ key, student, period }) => key in typed.value && typed.value[key]?.trim() !== saved(student, period)));

const { saving, message, errors, submit } = useForm();
const wrong = ref<Partial<Record<Cell, string>>>({});
const type = (key: Cell, text: string) => {
  typed.value[key] = text;
  const { [key]: _, ...rest } = wrong.value;
  wrong.value = rest;
  if (!Object.keys(rest).length) message.value = '';
};
const { leavingTo, leave } = useLeaving(() => changed.value.length > 0, true);

const table = ref<HTMLElement>();
const save = async () => {
  const sent = changed.value;
  wrong.value = {};
  let answer: ClassGrades | undefined;
  const isDone = await submit(async () => {
    answer = (await apiRequest<{ data: ClassGrades }>(url, 'PUT', {
      grades: sent.map(({ key, student, period }) => ({ student_uuid: student.uuid, period, grade: typed.value[key]?.trim().replace(',', '.') || null })),
    })).data;
  });
  if (isDone && answer) {
    data.value = answer;
    typed.value = {};
    useToast().success(`Saved ${counted(sent.length, 'grade', 'grades')}.`);
    return;
  }
  // A problem is about the place in what was sent, like "grades.3.grade".
  wrong.value = Object.fromEntries(Object.entries(errors.value).flatMap(([name, text]) => {
    const cell = sent[Number(name.split('.')[1])];
    return cell ? [[cell.key, text]] : [];
  }));
  await nextTick();
  table.value?.querySelector<HTMLElement>('[aria-invalid=true]')?.focus();
};
</script>

<template>
  <section aria-labelledby="grades-title">
    <form novalidate @submit.prevent="save">
      <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <h2 id="grades-title" class="text-lg font-semibold">Grades</h2>
        <button v-if="item.term.is_open && data?.students.length" type="submit" class="pill-primary disabled:cursor-not-allowed disabled:opacity-60" :disabled="saving || !changed.length">{{ saving ? 'Please wait…' : 'Save grades' }}</button>
      </div>
      <p class="mt-1 text-sm text-app-muted">{{ item.term.is_open ? 'From 0 to 100. Students enrolled for this term see them in their portal once you save.' : `${item.term.name} is closed, so its grades can't change anymore.` }}</p>
      <AppAlert v-if="message" :message="message" class="mt-3" />
      <AppLoad :data="data" :error="error" what="the grades" @retry="refresh()">
        <div v-if="data?.students.length" ref="table" class="mt-3 overflow-x-auto rounded-xl bg-app-card">
          <table class="w-full text-left text-sm">
            <thead class="border-b border-app-line">
              <tr>
                <th scope="col" class="sticky left-0 z-10 bg-app-card px-4 py-3 font-semibold sm:px-6">Student</th>
                <th v-for="period in data.periods" :key="period.value" scope="col" class="w-28 whitespace-nowrap px-2 py-3 font-semibold last:pr-4 sm:last:pr-6">{{ period.label }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-app-line">
              <tr v-for="student in data.students" :key="student.uuid">
                <th scope="row" class="sticky left-0 z-10 min-w-36 bg-app-card px-4 py-2.5 font-normal sm:px-6">
                  <span class="flex items-center gap-3"><AppAvatar :person="student" class="size-9 bg-app-raised text-xs max-sm:hidden" /><span class="min-w-0"><span class="block break-words font-medium">{{ student.name }}</span><span class="text-app-muted">{{ student.student_number }}</span></span></span>
                </th>
                <td v-for="period in data.periods" :key="period.value" class="px-2 py-2.5 align-top last:pr-4 sm:last:pr-6">
                  <input
                    v-if="item.term.is_open"
                    :value="typed[`${student.uuid} ${period.value}`] ?? saved(student, period.value)"
                    inputmode="decimal"
                    autocomplete="off"
                    :readonly="saving"
                    maxlength="6"
                    class="app-input !mt-0 w-24 tabular-nums"
                    :class="wrong[`${student.uuid} ${period.value}`] ? '!border-app-danger' : ''"
                    :aria-label="`${period.label} of ${student.name}`"
                    :aria-invalid="!!wrong[`${student.uuid} ${period.value}`]"
                    @input="type(`${student.uuid} ${period.value}`, ($event.target as HTMLInputElement).value)"
                  />
                  <span v-else class="tabular-nums">{{ saved(student, period.value) || '-' }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else class="mt-3 text-app-muted">Nobody is in class {{ item.code }} yet.</p>
      </AppLoad>
    </form>
    <AppDialog v-if="leavingTo" title="Discard your changes?" @close="leavingTo = ''">
      <p class="leading-relaxed text-app-muted">The grades you typed aren't saved yet.</p>
      <template #buttons>
        <button type="button" class="app-button !px-6" @click="leavingTo = ''">Keep editing</button>
        <button type="button" class="pill bg-danger text-white hover:brightness-90" @click="leave()">Discard</button>
      </template>
    </AppDialog>
  </section>
</template>
