<script setup lang="ts">
import type { MicrosoftAccount, School, TermEnrollment } from '~/api/types';

/** On paper for a new student: their school email, first password and how to log in. Only for AppPaper. */
const props = defineProps<{ enrollment: TermEnrollment; account: MicrosoftAccount; /** With its address. */ school?: School }>();
const site = useRequestURL().host;
const details = computed(() => [
  { label: 'Name', value: props.enrollment.name },
  { label: 'Student number', value: props.enrollment.student?.student_number },
  { label: 'Program', value: props.enrollment.program.name, isWide: true },
]);
</script>

<template>
  <PaperSheet title="Student log in slip" :school="school" :term="enrollment.term.name">
    <PaperDetails title="Student" :items="details" />
    <section class="mt-[5mm] [break-inside:avoid]">
      <PaperHeading>Microsoft account</PaperHeading>
      <dl class="space-y-[2mm] border border-t-0 border-neutral-400 px-[2.5mm] py-[3mm]">
        <div class="flex items-baseline gap-[2mm]"><dt class="w-[29mm] shrink-0 text-neutral-700">School email</dt><dd class="min-w-0 flex-1 font-mono text-[12pt] font-semibold [overflow-wrap:anywhere]">{{ account.email }}</dd></div>
        <div class="flex items-baseline gap-[2mm]"><dt class="w-[29mm] shrink-0 text-neutral-700">First password</dt><dd class="min-w-0 flex-1 font-mono text-[12pt] font-semibold">{{ account.password }}</dd></div>
      </dl>
    </section>
    <section class="mt-[5mm] [break-inside:avoid]">
      <PaperHeading>How to log in the first time</PaperHeading>
      <div class="border border-t-0 border-neutral-400 px-[2.5mm] py-[2mm]">
        <ol class="list-decimal space-y-[1mm] pl-[5mm]">
          <li>Go to <strong class="font-semibold">{{ site }}</strong> and choose "Log in".</li>
          <li>Log in with Microsoft, with the school email and first password above.</li>
          <li>Microsoft asks you to choose your own password. Don't share it with anyone.</li>
        </ol>
        <p class="mt-[2mm] font-semibold">Keep this private until you have chosen your own password.</p>
      </div>
    </section>
  </PaperSheet>
</template>
