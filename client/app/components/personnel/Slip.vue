<script setup lang="ts">
import { renderSVG } from 'uqr';
import type { ClassRow, PasswordLink, School, Term, User } from '~/api/types';

/** On paper for an employee, like a registration form: who they are, what they teach and how they log in. Only for AppPaper. */
const props = defineProps<{
  person: User;
  link?: PasswordLink;
  /** Their first school, with its address. */
  school?: School;
  term?: Pick<Term, 'name'>;
  /** Of a teacher, in this term. */
  classes?: ClassRow[];
}>();

/** With more programs, only their short names, so it stays on one page. */
const MOST_NAMES = 6;

const site = useRequestURL().host;
const code = computed(() => (props.link ? renderSVG(props.link.url, { ecc: 'M', border: 4 }) : ''));

/** The ones that can be long take the whole width. */
const details = computed(() => {
  const { person } = props;
  return [
    { label: 'Name', value: person.name },
    { label: 'Employee number', value: person.employee_number },
    { label: 'Account type', value: roleLabel(person.role) },
    { label: 'Job title', value: person.position },
    { label: 'Employment type', value: EMPLOYMENT_TYPES.find(({ value }) => value === person.employment_type)?.label },
    { label: 'Date hired', value: person.hired_on && fullDate(person.hired_on) },
    { label: 'School email', value: person.email },
    { label: 'Mobile number', value: showPhone(person.phone ?? null) },
    { label: 'User ID', value: person.login_id },
    { label: 'Education', value: EDUCATIONS.find(({ value }) => value === person.education)?.label },
    { label: 'Specialization', value: person.specialization, isWide: true },
    { label: 'Address', value: addressText(person.current_address), isWide: true },
    { label: (person.schools?.length ?? 0) > 1 || person.role === 'super_admin' ? 'Schools' : 'School', value: person.schools?.map(({ name }) => name).join(', ') || branchesLabel(person), isWide: true },
    { label: 'Programs', value: person.programs?.map(({ name, code: short }) => (person.programs!.length > MOST_NAMES ? short : name)).join(', '), isWide: true },
  ];
});

const rows = computed(() => (props.classes ?? []).map(({ uuid, code: letter, course, school, schedules }) => (
  { key: uuid, code: course.code, title: course.title, note: (props.person.schools?.length ?? 0) > 1 ? school?.name : null, class: letter, units: course.units, schedules })));
const isFirstTime = computed(() => !!props.link || (props.person.uses_password !== false && !props.person.has_password));
</script>

<template>
  <PaperSheet title="Employee slip" :school="school" :term="term?.name">
    <PaperDetails title="Employee" :items="details" />
    <PaperClasses v-if="classes" title="Classes" :items="rows" :empty="term ? 'No classes in this term yet.' : 'No classes yet.'" one="class" many="classes" />

    <section class="mt-[5mm] [break-inside:avoid]">
      <PaperHeading>{{ isFirstTime ? 'How to log in the first time' : 'How to log in' }}</PaperHeading>
      <div class="flex items-start gap-[7mm] border border-t-0 border-neutral-400 px-[2.5mm] py-[2mm]">
        <div class="min-w-0 flex-1">
          <ol class="list-decimal space-y-[1mm] pl-[5mm]">
            <template v-if="link">
              <li>Scan the code with your phone, or type the link below in a browser.</li>
              <li>Choose your own password. Don't share it with anyone.</li>
            </template>
            <li v-else-if="person.uses_password !== false && !person.has_password">The school gives you a link to choose your own password. Ask the office for it if you don't have one.</li>
            <template v-if="person.uses_password === false">
              <li>Go to <strong class="font-semibold">{{ site }}</strong> and choose "Log in".</li>
              <li>Log in with Microsoft, with your school email.</li>
            </template>
            <template v-else>
              <li>Go to <strong class="font-semibold">{{ site }}</strong>, choose "Log in" and then "Admin log in".</li>
              <li>Type your User ID<template v-if="person.login_id">, <strong class="font-semibold [overflow-wrap:anywhere]">{{ person.login_id }}</strong>,</template> and your password.</li>
            </template>
          </ol>
          <template v-if="link">
            <p class="mt-[3mm] font-mono text-[9pt] leading-[1.4] [overflow-wrap:anywhere]">{{ link.url }}</p>
            <p class="mt-[2mm]">The link works once, until {{ longDate(link.expires_at) }}, {{ schoolTime(link.expires_at) }}.</p>
            <p class="mt-[1mm] font-semibold">Keep this private until you used it.</p>
          </template>
        </div>
        <!-- Only squares, made here from the text. -->
        <div v-if="code" class="size-[36mm] shrink-0" aria-hidden="true" v-html="code" />
      </div>
    </section>

    <PaperSignatures statement="I checked this slip, and my details are correct." :people="[{ name: person.name, who: 'Employee, signature and date' }, { name: 'For the school', who: 'Name, signature and date' }]" />
  </PaperSheet>
</template>
