<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { MicrosoftAccount, TermEnrollment } from '~/api/types';

/** The Microsoft account that was made for someone new, or that still has to be made. The password is only shown right after it was made. */
const props = defineProps<{ enrollment: TermEnrollment }>();
const emit = defineEmits<{ changed: [enrollment: TermEnrollment]; /** Someone else was faster. */ outdated: [message: string]; print: [] }>();

const accounts = useMicrosoftAccounts();
const account = computed(() => accounts.value[props.enrollment.uuid]);
const box = ref<HTMLElement>();

const { saving, message, submit } = useForm();
const make = () => submit(async () => {
  const { uuid } = props.enrollment;
  try {
    const { data, microsoft_account } = await apiRequest<{ data: TermEnrollment; microsoft_account: MicrosoftAccount }>(`/api/term-enrollments/${uuid}/microsoft-account`, 'POST');
    accounts.value = { ...accounts.value, [uuid]: microsoft_account };
    emit('changed', data);
    // The button that was pressed is gone now.
    await nextTick();
    box.value?.focus();
  } catch (error) {
    if (!(error instanceof ApiError) || error.status !== 409) throw error;
    emit('outdated', error.message);
  }
});
</script>

<template>
  <section v-if="account || enrollment.student?.awaits_microsoft" aria-labelledby="microsoft-account">
    <div v-if="account" ref="box" tabindex="-1" class="rounded-xl border-[1.5px] border-primary-500 bg-primary-500/10 p-5 outline-none">
      <h2 id="microsoft-account" class="font-semibold">Microsoft account</h2>
      <p class="mt-1 max-w-prose text-pretty leading-relaxed">Print this for {{ enrollment.name }}. Microsoft asks them to choose their own password the first time they log in.</p>
      <dl class="mt-4 flex flex-wrap gap-x-10 gap-y-3">
        <div class="min-w-0"><dt class="text-sm text-app-muted">School email</dt><dd class="mt-0.5 select-all text-lg font-semibold [overflow-wrap:anywhere]">{{ account.email }}</dd></div>
        <div><dt class="text-sm text-app-muted">First password</dt><dd class="mt-0.5 select-all font-mono text-lg font-semibold">{{ account.password }}</dd></div>
      </dl>
      <button type="button" class="pill-primary mt-4 gap-2 !px-5" @click="emit('print')"><AppIcon name="print" class="!size-4" />Print log in slip</button>
      <p class="mt-3 text-sm text-app-muted">You can't see the password again after you leave this page.</p>
    </div>

    <div v-else class="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-xl bg-app-raised p-5">
      <div class="min-w-0 flex-1 basis-56">
        <h2 id="microsoft-account" class="font-semibold">Microsoft account not made yet</h2>
        <p class="mt-1 max-w-prose text-pretty">{{ enrollment.name }} is enrolled, but can't log in until their account is made.</p>
      </div>
      <button type="button" class="pill-primary !px-5 disabled:opacity-60" :disabled="saving" @click="make">{{ saving ? 'Please wait…' : 'Try again' }}</button>
      <AppAlert :message="message" class="w-full" />
    </div>
  </section>
</template>
