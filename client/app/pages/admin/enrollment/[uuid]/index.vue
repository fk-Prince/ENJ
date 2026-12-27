<script setup lang="ts">
import type { EnrollmentClass, TermEnrollment } from '~/api/types';

/** One enrollment: how far it is, everything that was filled in, and what to do next. */
definePageMeta({ layout: 'admin' });

const { data: enrollment, error, refresh } = useApi<TermEnrollment>(`/api/term-enrollments/${useRoute().params.uuid}`);
useSeoMeta({ title: () => `${enrollment.value?.name || 'Enrollment'} | ENJ Universal Skills Development Institute` });

const program = computed(() => {
  const { program: { name, level }, year_level, term, school } = enrollment.value!;
  return [name, yearLevelText(level, year_level), term.name, school.name].filter(Boolean).join(', ');
});

const title = ref<HTMLElement>();
const problem = ref('');
/** The API answers with how it is now. The button that was used is gone, so the keyboard goes to the top. */
const show = async (saved: TermEnrollment) => {
  problem.value = '';
  enrollment.value = saved;
  await nextTick();
  title.value?.focus();
};
const reload = async (message: string) => {
  problem.value = message;
  await refresh();
};
const list = useState('enrollment-list', () => '/admin/enrollment');

/** The subject whose class changes. */
const changing = ref<EnrollmentClass>();
const changed = (saved: TermEnrollment) => {
  changing.value = undefined;
  problem.value = '';
  enrollment.value = saved;
};
/** Someone who went to another class isn't only in their section anymore. */
const inSection = computed(() => {
  const { academic_status, section, classes } = enrollment.value!;
  return academic_status !== 'irregular' && classes?.every(({ code }) => code === section) ? section : null;
});

const { schools } = useSchools();
const school = computed(() => schools.value.find(({ uuid }) => uuid === enrollment.value?.school.uuid));
/** The subjects and the enrollment fee are fixed once it is approved. */
const hasForm = computed(() => ['approved', 'paid', 'enrolled'].includes(enrollment.value?.status ?? ''));
const paper = useTemplateRef('paper');
const accounts = useMicrosoftAccounts();
const account = computed(() => (enrollment.value ? accounts.value[enrollment.value.uuid] : undefined));
const slip = useTemplateRef('slip');
onBeforeUnmount(() => { accounts.value = {}; });

const isAdding = ref(false);
const added = (saved: TermEnrollment) => {
  isAdding.value = false;
  problem.value = '';
  enrollment.value = saved;
};
</script>

<template>
  <div>
    <EnrollmentBack />
    <AppLoad :data="enrollment" :error="error" what="this enrollment" class="mt-2" @retry="refresh()">
      <div v-if="enrollment" class="mt-1 space-y-6">
        <header>
          <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <h1 ref="title" tabindex="-1" class="min-w-0 text-balance break-words text-2xl font-semibold leading-tight outline-none sm:text-3xl">{{ enrollment.name || 'No name yet' }}</h1>
            <span class="rounded-full px-3 py-1 text-sm font-medium" :class="enrollmentStatus(enrollment.status).badge"><span class="sr-only">Status: </span>{{ enrollmentStatus(enrollment.status).label }}</span>
          </div>
          <p class="mt-2 break-words text-app-muted">{{ program }}</p>
          <dl v-if="enrollment.student" class="mt-4 flex flex-wrap gap-x-10 gap-y-3">
            <div><dt class="text-sm text-app-muted">Student number</dt><dd class="mt-0.5 text-xl font-semibold tabular-nums">{{ enrollment.student.student_number }}</dd></div>
            <div class="min-w-0"><dt class="text-sm text-app-muted">School email</dt><dd class="mt-0.5 break-words text-xl">{{ enrollment.student.email }}</dd></div>
          </dl>
          <EnrollmentActions :enrollment="enrollment" class="mt-5" @changed="show" @removed="navigateTo(list)" @outdated="reload">
            <button v-if="hasForm" type="button" class="app-button gap-2 !px-5" @click="paper?.print()"><AppIcon name="print" class="!size-4" />Print form</button>
          </EnrollmentActions>
          <EnrollmentAccount :enrollment="enrollment" class="mt-6" @changed="changed" @outdated="reload" @print="slip?.print()" />
        </header>

        <AppAlert :message="problem" />
        <section v-if="enrollment.return_note" aria-labelledby="return-note" class="app-card">
          <h2 id="return-note" class="font-semibold">{{ enrollment.status === 'returned' ? 'Returned for correction' : 'Was returned for correction before' }}</h2>
          <p class="mt-1 max-w-prose whitespace-pre-line break-words">{{ enrollment.return_note }}</p>
        </section>
        <p v-if="!enrollment.term.is_open && enrollment.status !== 'enrolled'" class="flex items-start gap-3 rounded-lg bg-app-raised px-4 py-3 text-sm"><AppIcon name="lock" class="mt-px !size-[1.125rem]" />{{ enrollment.term.name }} is closed, so nobody can be enrolled in it.</p>

        <EnrollmentStages :enrollment="enrollment" class="app-card" />
        <EnrollmentPayment v-if="['approved', 'paid'].includes(enrollment.status) || enrollment.payments?.length || enrollment.price_plan || enrollment.covered_by" :enrollment="enrollment" class="app-card sm:px-7 sm:py-6" />
        <section v-if="enrollment.classes?.length" aria-labelledby="timetable" class="app-card sm:px-7 sm:py-6">
          <h2 id="timetable" class="font-semibold">{{ inSection ? `Weekly timetable of section ${inSection}` : 'Weekly timetable' }}</h2>
          <AppTimetable :classes="enrollmentTimes(enrollment.classes)" class="mt-4" />
        </section>
        <EnrollmentSummary :enrollment="enrollment" :can-add-documents="!enrollment.can_change" :can-change-class="enrollment.status === 'enrolled' && enrollment.term.is_open" class="app-card sm:px-7 sm:py-6" @edit="isAdding = true" @change-class="changing = $event" />
      </div>
    </AppLoad>

    <AppPaper v-if="enrollment && hasForm" ref="paper"><EnrollmentForm :enrollment="enrollment" :school="school" /></AppPaper>
    <AppPaper v-if="enrollment && account" ref="slip"><EnrollmentLoginSlip :enrollment="enrollment" :account="account" :school="school" /></AppPaper>
    <EnrollmentChangeClass v-if="changing && enrollment" :enrollment="enrollment" :item="changing" @close="changing = undefined" @saved="changed" @outdated="changing = undefined; reload($event)" />
    <EnrollmentPapers v-if="isAdding && enrollment" :enrollment="enrollment" @close="isAdding = false" @saved="added" />
  </div>
</template>
