<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { MicrosoftAccount, TermEnrollment } from '~/api/types';

/** What can be done with an enrollment now, and the popups for it. */
const props = defineProps<{ enrollment: TermEnrollment }>();
const emit = defineEmits<{ changed: [enrollment: TermEnrollment]; removed: []; /** Someone else was faster. */ outdated: [message: string] }>();

const url = computed(() => `/api/term-enrollments/${props.enrollment.uuid}`);
const name = computed(() => props.enrollment.name || 'this student');
/** Someone new gets an account when they are enrolled. */
const isNew = computed(() => !props.enrollment.student);
/** Their school email is typed when the Microsoft account exists already. */
const needsEmail = computed(() => isNew.value && !props.enrollment.makes_microsoft);
const accounts = useMicrosoftAccounts();

const classes = computed(() => props.enrollment.classes ?? []);

const open = ref<'approve' | 'return' | 'enroll' | 'delete'>();
const close = () => { open.value = undefined; };
/** Closes first: while a popup is open, nothing behind it can get the focus. */
const done = (saved: TermEnrollment) => {
  close();
  emit('changed', saved);
};
const { saving, message, errors, submit } = useForm();
const start = (action: 'return' | 'enroll') => {
  message.value = '';
  errors.value = {};
  open.value = action;
};

/** Answers nothing when someone else changed or removed it in the meantime. The page says so and loads it again. */
const send = async <T,>(path: string, params: object = {}, method: 'POST' | 'DELETE' = 'POST') => {
  try {
    return { answer: await apiRequest<T>(`${url.value}${path}`, method, params) };
  } catch (error) {
    if (!(error instanceof ApiError) || ![404, 409].includes(error.status ?? 0)) throw error;
    emit('outdated', error.message);
  }
};
const move = async (path: string, params?: object) => (await send<{ data: TermEnrollment }>(path, params))?.answer.data;

const approve = async () => {
  const saved = await move('/approve');
  if (!saved) return;
  useToast().success(`Approved the enrollment of ${name.value}.`, saved.status === 'paid' ? 'Nothing has to be paid first, so you can enroll them now.' : 'The cashier can receive the enrollment fee now.');
  done(saved);
};
const remove = async () => {
  if (!(await send('', {}, 'DELETE'))) return;
  useToast().success('Deleted the enrollment.');
  emit('removed');
};

const form = ref<HTMLFormElement>();
const formId = useId();
/** Stays when the popup is closed by accident. */
const note = ref('');
const email = ref('');
const run = async (action: () => Promise<void>) => {
  if (await submit(action)) {
    close();
    return;
  }
  await nextTick();
  const wrong = form.value?.querySelector<HTMLElement>('[aria-invalid=true]');
  if (wrong) wrong.focus();
  // The message is on top, and the popup can be scrolled down.
  else form.value?.scrollIntoView({ block: 'start' });
};
const giveBack = () => run(async () => {
  const saved = await move('/return', { note: note.value.trim() });
  if (!saved) return;
  note.value = '';
  useToast().success(`Returned the enrollment of ${name.value}.`);
  done(saved);
});
const enroll = () => run(async () => {
  const sent = await send<{ data: TermEnrollment; microsoft_account: MicrosoftAccount | null }>('/enroll', needsEmail.value ? { email: email.value.trim() } : {});
  if (!sent) return;
  const { data: saved, microsoft_account: account } = sent.answer;
  if (account) accounts.value = { ...accounts.value, [saved.uuid]: account };
  useToast().success(`${name.value} is enrolled.`, saved.student ? `Student number ${saved.student.student_number}.` : undefined);
  done(saved);
});
</script>

<template>
  <div class="flex flex-wrap gap-2.5">
    <NuxtLink v-if="enrollment.can_change" :to="enrollmentEditPath(enrollment.uuid)" class="pill-primary !px-6">Continue</NuxtLink>
    <button v-if="enrollment.status === 'pending'" type="button" class="pill-primary !px-6" @click="open = 'approve'">Approve</button>
    <button v-if="enrollment.status === 'paid' && enrollment.term.is_open" type="button" class="pill-primary !px-6" @click="start('enroll')">Enroll</button>
    <button v-if="['pending', 'approved', 'paid'].includes(enrollment.status)" type="button" class="app-button gap-2 !px-5" @click="start('return')"><AppIcon name="undo" class="!size-4" />Return for correction</button>
    <button v-if="enrollment.status !== 'enrolled' && !enrollment.payments?.length" type="button" class="app-button gap-2 !px-5" @click="open = 'delete'"><AppIcon name="trash" class="!size-4" />Delete</button>

    <slot />

    <AppConfirm v-if="open === 'approve'" title="Approve enrollment?" button="Approve" safe wide :action="approve" @close="close">
      The cashier can receive the enrollment fee of {{ name }} after this. The information can't be changed anymore, unless you return it for correction.
      <template #details><AppTimetable :classes="enrollmentTimes(classes)" class="mt-6" /></template>
    </AppConfirm>
    <AppConfirm v-if="open === 'delete'" title="Delete enrollment?" button="Delete" :action="remove" @close="close">What was filled in for {{ name }} in {{ enrollment.term.name }} and the documents will be gone. You can't undo this.</AppConfirm>

    <AppDialog v-if="open === 'return'" title="Return for correction" :can-close="() => !saving" @close="close">
      <form :id="formId" ref="form" novalidate @submit.prevent="giveBack">
        <AppAlert :message="errors.note ? '' : message" class="mb-4" />
        <AppInput v-model="note" label="What has to be corrected?" required autofocus :rows="4" :maxlength="1000" :disabled="saving" :error="errors.note" />
      </form>
      <template #buttons>
        <button type="button" class="app-button !px-6" :disabled="saving" @click="close">Cancel</button>
        <button type="submit" :form="formId" class="pill-primary disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : 'Return' }}</button>
      </template>
    </AppDialog>

    <AppDialog v-if="open === 'enroll'" wide :title="`Enroll ${name}`" :can-close="() => !saving" @close="close">
      <form :id="formId" ref="form" novalidate @submit.prevent="enroll">
        <AppAlert :message="needsEmail && errors.email ? '' : message" class="mb-4" />
        <div class="divide-y divide-app-line [&>*]:py-5 [&>:first-child]:pt-0 [&>:last-child]:pb-0">
          <EnrollmentPayment :enrollment="enrollment" only-valid />
          <section aria-label="Section">
            <h2 class="font-semibold">{{ enrollment.academic_status === 'irregular' ? 'Irregular student' : `Section ${enrollment.section}` }}</h2>
            <p class="mt-1 text-sm text-app-muted">{{ enrollment.program.name }}, {{ counted(classes.length, 'class', 'classes') }}, {{ counted(unitsOf(classes), 'unit', 'units') }} in {{ enrollment.term.name }}</p>
            <AppTimetable :classes="enrollmentTimes(classes)" class="mt-4" />
          </section>
          <section aria-label="Account">
            <template v-if="needsEmail">
              <AppInput v-model="email" label="School email" type="email" required autocomplete="off" :maxlength="255" :disabled="saving" :error="errors.email" class="sm:max-w-md" />
              <p class="mt-3 text-pretty text-sm text-app-muted">They log in with Microsoft using this email. Their student number is made now.</p>
            </template>
            <p v-else-if="isNew" class="text-pretty text-sm text-app-muted">Their student number, school email and Microsoft account are made now. You can print how they log in after this.</p>
            <p v-else class="text-pretty text-sm text-app-muted">Their student number stays {{ enrollment.student?.student_number }}.</p>
          </section>
        </div>
      </form>
      <template #buttons>
        <button type="button" class="app-button !px-6" :disabled="saving" @click="close">Cancel</button>
        <button type="submit" :form="formId" class="pill-primary disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : 'Enroll' }}</button>
      </template>
    </AppDialog>
  </div>
</template>
