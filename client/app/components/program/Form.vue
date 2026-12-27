<script setup lang="ts">
import type { PricePlan, Program } from '~/api/types';
import type { IconName } from '~/components/app/Icon.vue';

/** Adding or changing a program, on a page of its own like a school. */
const props = defineProps<{ program?: Program }>();
useHead({ htmlAttrs: { class: 'has-bar' } });

const old = props.program;
// The prices have the names the server uses for their problems.
const form = reactive<{ name: string; code: string; level: string; years: number | ''; max_units: number | ''; enrollment_fee: number | ''; miscellaneous_fee: number | ''; exams_per_term: number | ''; description: string } & Record<`prices.${PricePlan}`, number | ''>>({
  name: old?.name ?? '', code: old?.code ?? '', level: old?.level ?? '', years: old?.years ?? '', max_units: old?.max_units ?? 24, enrollment_fee: old?.enrollment_fee ?? '', miscellaneous_fee: old?.miscellaneous_fee ?? '', exams_per_term: old?.exams_per_term ?? '', description: old?.description ?? '',
  'prices.exam': old?.prices.exam ?? '', 'prices.term': old?.prices.term ?? '', 'prices.year': old?.prices.year ?? '', 'prices.whole': old?.prices.whole ?? '',
});

/** Optional, and only while adding. Afterwards they are on the page of the program. */
const courses = ref<ProgramCourseItem[]>([]);

const ICONS: Record<string, IconName> = { senior_high: 'school', college: 'teacher', tech_voc: 'settings' };
/** The usual number of years of a type, until someone types another one. */
const USUAL: Record<string, number> = { senior_high: 2, college: 4 };
watch(() => form.level, (level, before) => {
  if (form.years === '' || form.years === USUAL[before]) form.years = USUAL[level] ?? '';
});

/** What one semester costs when it is paid per exam. That price is only the exam part. */
const examTotal = computed(() => {
  const { 'prices.exam': price, exams_per_term: count, enrollment_fee, miscellaneous_fee } = form;
  if (!price || !count) return '';
  return `${peso(Number(enrollment_fee) + Number(miscellaneous_fee) + price * count)} per semester with ${counted(count, 'exam', 'exams')}`;
});

const { saving, message, errors, submit } = useForm();
/** These prices have the fees in them, so what is wrong with them can depend on a fee. */
const WITH_FEES = ['prices.term', 'prices.year', 'prices.whole'];
// A problem is gone once its field changes, so the message on top counts only what is left.
watch(() => ({ fields: { ...form } as Record<string, unknown>, rows: courses.value.map((row) => ({ ...row })) }), (now, before) => {
  const isFeeChanged = ['enrollment_fee', 'miscellaneous_fee'].some((name) => now.fields[name] !== before.fields[name]);
  const left = Object.entries(errors.value).flatMap(([name, text]) => {
    if (isFeeChanged && WITH_FEES.includes(name)) return [];
    const [field = '', index, part] = name.split('.');
    if (field !== 'courses') return now.fields[name] === before.fields[name] ? [[name, text]] : [];
    if (index === undefined) return now.rows.length === before.rows.length ? [[name, text]] : [];
    // Rows are counted, so find where this one is now.
    const old = before.rows[Number(index)];
    const place = now.rows.findIndex(({ key }) => key === old?.key);
    const kind = part as 'uuid' | 'code' | 'title' | 'units';
    return place >= 0 && now.rows[place]![kind] === old![kind] ? [[`courses.${place}.${part}`, text]] : [];
  });
  if (left.map(([name]) => name).join() === Object.keys(errors.value).join()) return;
  errors.value = Object.fromEntries(left);
  if (!left.length) message.value = '';
});
const problem = computed(() => {
  const count = Object.keys(errors.value).length;
  if (!count) return message.value;
  return count === 1 ? 'Please check the marked field.' : `Please check the ${count} marked fields.`;
});

const { leavingTo, leave } = useLeaving(() => [form, courses.value]);
const back = old ? programPath(old.uuid) : '/admin/programs';
const box = ref<HTMLFormElement>();
const save = async () => {
  let answer: Program | undefined;
  const isDone = await submit(async () => {
    answer = (await apiRequest<{ data: Program }>(old ? `/api/programs/${old.uuid}` : '/api/programs', old ? 'PUT' : 'POST', {
      name: form.name,
      code: form.code,
      level: form.level,
      years: form.years,
      max_units: form.max_units,
      description: form.description,
      enrollment_fee: form.enrollment_fee,
      miscellaneous_fee: form.miscellaneous_fee,
      prices: { exam: form['prices.exam'], term: form['prices.term'], year: form['prices.year'], whole: form['prices.whole'] },
      exams_per_term: form['prices.exam'] === '' ? null : form.exams_per_term,
      ...(courses.value.length ? { courses: courses.value.map(({ uuid, code, title, units }) => (uuid ? { uuid } : { code, title, units })) } : {}),
    })).data;
  });
  if (isDone && answer) {
    useToast().success(old ? `Saved ${form.name}.` : `Added ${form.name}.`, old || courses.value.length ? undefined : 'Now you can add its courses.');
    await leave(programPath(answer.uuid));
    return;
  }
  await nextTick();
  await nextTick();
  const wrong = box.value?.querySelector<HTMLElement>('[aria-invalid=true]');
  if (wrong) wrong.focus();
  else window.scrollTo({ top: 0 });
};
const id = useId();
</script>

<template>
  <!-- Fills the page below the top bar, up to its edges, like the form of a school. -->
  <div class="-mx-4 -mb-14 flex min-h-[calc(100dvh-5.25rem)] flex-col bg-app-card px-4 pt-5 sm:-mx-7 sm:px-7">
    <h1 class="flex min-h-11 items-center break-words text-2xl font-semibold">{{ old ? `Edit ${old.name}` : 'Add program' }}</h1>
    <AppAlert :message="problem" class="mt-4" />

    <form ref="box" novalidate class="mt-4 flex flex-1 flex-col" @submit.prevent="save">
      <!-- Nothing can be typed while it is saving, it would get lost. -->
      <div :inert="saving" class="divide-y divide-app-line">
        <section :aria-labelledby="`${id}-name`" class="grid gap-x-10 gap-y-5 py-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
          <h2 :id="`${id}-name`" class="font-semibold">Name</h2>
          <div class="grid gap-x-8 gap-y-6 sm:grid-cols-[minmax(0,1fr)_14rem]">
            <AppInput v-model="form.name" label="Program name" required :maxlength="150" autocomplete="off" placeholder="BS Information Technology" :error="errors.name" />
            <AppInput v-model="form.code" label="Short name" required :maxlength="20" autocomplete="off" placeholder="BSIT" :error="errors.code" />
          </div>
        </section>

        <section :aria-labelledby="`${id}-type`" class="grid gap-x-10 gap-y-5 py-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
          <h2 :id="`${id}-type`" class="font-semibold">Type, length and units</h2>
          <div class="grid gap-x-8 gap-y-6 sm:grid-cols-[repeat(2,minmax(0,14rem))_minmax(0,1fr)]">
            <fieldset class="min-w-0 sm:col-span-full" :aria-describedby="errors.level ? `${id}-level` : undefined">
              <legend class="app-label">Type<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span></legend>
              <div class="mt-1.5 grid gap-3 xl:grid-cols-3">
                <label
                  v-for="type in PROGRAMS"
                  :key="type.value"
                  class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border-[1.5px] px-4 text-sm font-medium transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/50"
                  :class="form.level === type.value ? 'border-primary-500 bg-primary-500/10' : errors.level ? 'border-app-danger bg-app-bg' : 'border-app-line bg-app-bg hover:bg-app-raised'"
                >
                  <input v-model="form.level" type="radio" name="level" :value="type.value" class="sr-only" :aria-invalid="!!errors.level" />
                  <AppIcon :name="ICONS[type.value]!" :class="form.level === type.value ? 'text-app-link' : 'text-app-muted'" />
                  {{ type.label }}
                  <AppIcon v-if="form.level === type.value" name="check" class="ml-auto !size-4 text-app-link" />
                </label>
              </div>
              <p v-if="errors.level" :id="`${id}-level`" class="mt-1.5 text-xs text-app-danger">{{ errors.level }}</p>
            </fieldset>
            <AppInput v-model="form.years" label="How long it takes (years)" required type="number" min="1" max="6" :error="errors.years" />
            <AppInput v-model="form.max_units" label="Maximum units per term" required type="number" min="1" max="60" :error="errors.max_units" />
          </div>
        </section>

        <section :aria-labelledby="`${id}-prices`" class="grid gap-x-10 gap-y-5 py-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
          <h2 :id="`${id}-prices`" class="font-semibold">Prices</h2>
          <div class="space-y-8">
            <div class="grid gap-x-8 gap-y-6 sm:max-w-2xl sm:grid-cols-2">
              <AppInput v-model="form.enrollment_fee" label="Enrollment fee per term (₱)" type="number" min="0" step="0.01" inputmode="decimal" hint="Leave empty if any amount is enough. 0 means nothing to pay." :error="errors.enrollment_fee" />
              <AppInput v-model="form.miscellaneous_fee" label="Miscellaneous (₱)" type="number" min="0" step="0.01" inputmode="decimal" :error="errors.miscellaneous_fee" />
            </div>
            <fieldset class="min-w-0">
              <legend class="text-pretty text-sm"><span class="font-semibold">Tuition</span> <span class="text-app-muted">The whole amount, with the enrollment fee and miscellaneous in it. Leave empty what you don't offer.</span></legend>
              <div class="mt-4 grid gap-x-8 gap-y-6 sm:max-w-2xl sm:grid-cols-2">
                <AppInput v-model="form['prices.exam']" label="Per exam or quarter (₱)" type="number" min="0.01" step="0.01" inputmode="decimal" :hint="examTotal" :error="errors['prices.exam']" />
                <AppInput v-if="form['prices.exam'] !== ''" v-model="form.exams_per_term" label="Exams or quarters in a semester" required type="number" min="1" max="8" :error="errors.exams_per_term" />
                <AppInput v-model="form['prices.term']" label="Per semester (₱)" type="number" min="0.01" step="0.01" inputmode="decimal" class="sm:col-start-1" :error="errors['prices.term']" />
                <AppInput v-model="form['prices.year']" label="Per school year (₱)" type="number" min="0.01" step="0.01" inputmode="decimal" :error="errors['prices.year']" />
                <AppInput v-model="form['prices.whole']" label="Whole program (₱)" type="number" min="0.01" step="0.01" inputmode="decimal" :error="errors['prices.whole']" />
              </div>
            </fieldset>
          </div>
        </section>

        <section :aria-labelledby="`${id}-about`" class="grid gap-x-10 gap-y-5 py-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
          <h2 :id="`${id}-about`" class="font-semibold">About</h2>
          <AppInput v-model="form.description" label="Description" :rows="6" :maxlength="2000" :error="errors.description" />
        </section>

        <section v-if="!old" :aria-labelledby="`${id}-courses`" class="grid gap-x-10 gap-y-5 py-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
          <h2 :id="`${id}-courses`" class="font-semibold">Courses <span class="font-normal text-app-muted">(optional)</span></h2>
          <ProgramCourses v-model="courses" :errors="errors" />
        </section>
      </div>

      <div class="-mx-4 mt-auto px-4 pt-8 sm:sticky sm:bottom-0 sm:z-10 sm:-mx-7 sm:px-7">
        <div class="-mx-4 flex flex-wrap items-center gap-3 border-t border-app-line bg-app-card px-4 py-4 sm:-mx-7 sm:px-7">
          <NuxtLink :to="back" class="app-button !px-6">Cancel</NuxtLink>
          <p class="text-xs text-app-muted"><span class="text-app-danger" aria-hidden="true">*</span> Required</p>
          <button type="submit" class="pill-primary ml-auto disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : old ? 'Save changes' : 'Add program' }}</button>
        </div>
      </div>
    </form>

    <AppDialog v-if="leavingTo" title="Discard changes?" @close="leavingTo = ''">
      <p class="leading-relaxed text-app-muted">What you changed here isn't saved yet.</p>
      <template #buttons>
        <button type="button" class="app-button !px-6" @click="leavingTo = ''">Keep editing</button>
        <button type="button" class="pill bg-danger text-white hover:brightness-90" @click="leave()">Discard</button>
      </template>
    </AppDialog>
  </div>
</template>
