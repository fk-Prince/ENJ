<script setup lang="ts">
import type { EnrollmentClass, TermEnrollment, TitledDocument } from '~/api/types';

/** Everything that was filled in, one part for each step. In the form each part can be edited, on the page of an enrollment only documents can be added. */
const props = defineProps<{ enrollment: TermEnrollment; /** By the id of the step, like "subjects". */ problems?: Record<string, string>; editable?: boolean; canAddDocuments?: boolean; /** Of someone who is enrolled. */ canChangeClass?: boolean }>();
defineEmits<{ edit: [step: number]; changeClass: [item: EnrollmentClass] }>();

const PREVIOUS_SCHOOL = 2;
const SUBJECTS = 3;
const DOCUMENTS = 4;
const id = useId();
const today = useToday();
const day = (date: string) => formatDate(date, { month: 'long', day: 'numeric', year: 'numeric' });
const parts = ENROLLMENT_STEPS.slice(0, ENROLLMENT_REVIEW_STEP - 1);

const classes = computed(() => props.enrollment.classes ?? []);
const units = computed(() => classes.value.reduce((sum, item) => sum + item.course.units, 0));

/** Per step, what was filled in. */
const sections = computed<{ label: string; value?: string | null | false }[][]>(() => {
  const { student_type, student, school, program, year_level, term, info, previous_school: previous, academic_status: academic, section } = props.enrollment;
  return [
    [
      { label: 'Student type', value: studentTypeLabel(student_type) },
      ...(student ? [{ label: 'Student number', value: student.student_number }] : []),
      { label: 'School', value: school.name },
      { label: 'Program', value: program.name },
      ...(program.level === 'tech_voc' ? [] : [{ label: program.level === 'senior_high' ? 'Grade level' : 'Year level', value: yearLevelText(program.level, year_level) }]),
      { label: 'Term', value: term.name },
    ],
    [
      { label: 'Full name', value: info && [info.first_name, info.middle_name, info.last_name, info.suffix].filter(Boolean).join(' ') },
      { label: 'Date of birth', value: info?.birth_date && day(info.birth_date) },
      { label: 'Sex', value: info?.sex && { male: 'Male', female: 'Female' }[info.sex] },
      { label: 'Mobile number', value: showPhone(info?.phone ?? null) },
      { label: 'Personal email', value: info?.email },
      ...(program.level === 'senior_high' ? [{ label: 'LRN', value: info?.lrn }] : []),
      { label: 'Address', value: addressText(info?.address) },
      { label: 'Guardian', value: [info?.guardian_name, info?.guardian_relationship].filter(Boolean).join(', ') },
      { label: 'Phone number of the guardian', value: showPhone(info?.guardian_phone ?? null) },
    ],
    [
      { label: 'School', value: previous?.name },
      { label: 'Last level completed', value: previous?.level },
      { label: 'School year', value: previous?.school_year },
    ],
    [
      { label: 'Academic status', value: academic && { regular: 'Regular', irregular: 'Irregular' }[academic] },
      ...(academic === 'irregular' ? [] : [{ label: 'Section', value: section }]),
      { label: 'Units', value: !!classes.value.length && `${units.value} of ${program.max_units}` },
    ],
    [],
  ];
});

/** Required, but not here and without a day it will follow. */
const missing = computed(() => {
  const { required_documents: required = [], documents = [], to_follow = [] } = props.enrollment;
  return required.filter((title) => ![...documents, ...to_follow].some((item) => item.title === title));
});
const hasDocuments = computed(() => !!(props.enrollment.documents?.length || props.enrollment.to_follow?.length || missing.value.length));

const { saving, message, submit } = useForm();
const download = (item: TitledDocument) => submit(async () => saveFile(await fetchFrom(`/api/term-enrollments/${props.enrollment.uuid}/documents/${item.id}`), item.name));
</script>

<template>
  <div class="divide-y divide-app-line">
    <section v-for="(rows, index) in sections" :key="parts[index]!.id" :aria-labelledby="`${id}-${index}`" class="py-6 first:pt-0 last:pb-0">
      <div class="flex min-h-11 items-center justify-between gap-4">
        <!-- In the form, the name of the step is above it. -->
        <component :is="editable ? 'h3' : 'h2'" :id="`${id}-${index}`" class="font-semibold">{{ parts[index]!.title }}</component>
        <button v-if="editable" type="button" class="min-h-11 px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline" :aria-label="`Edit ${parts[index]!.title.toLowerCase()}`" @click="$emit('edit', index + 1)">Edit</button>
        <button v-else-if="canAddDocuments && index === DOCUMENTS" type="button" class="app-button gap-2" @click="$emit('edit', index + 1)"><AppIcon name="plus" class="!size-4" />Add documents</button>
      </div>
      <AppAlert :message="problems?.[parts[index]!.id] ?? ''" class="mb-4 mt-2" />

      <dl v-if="index !== DOCUMENTS" class="mt-1 grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
        <div v-for="row in rows" :key="row.label" class="min-w-0">
          <dt class="text-app-muted">{{ row.label }}</dt>
          <dd class="mt-0.5 break-words" :class="row.value ? 'font-medium' : 'italic text-app-muted'">{{ row.value || 'Not filled in' }}</dd>
        </div>

        <div v-if="index === PREVIOUS_SCHOOL && enrollment.student_type === 'transferee'" class="min-w-0 sm:col-span-full">
          <dt class="text-app-muted">Subjects to credit</dt>
          <dd class="mt-0.5">
            <ul v-if="enrollment.credits?.length" class="space-y-1.5">
              <li v-for="credit in enrollment.credits" :key="credit.course.uuid" class="break-words"><span class="font-medium">{{ credit.title }}</span><span class="text-app-muted">, grade {{ credit.grade }}, {{ counted(credit.units, 'unit', 'units') }}, counts as {{ credit.course.title }}</span></li>
            </ul>
            <span v-else class="italic text-app-muted">None</span>
          </dd>
        </div>

        <template v-if="index === SUBJECTS">
          <div class="min-w-0 sm:col-span-full">
            <dt class="text-app-muted">Subjects</dt>
            <dd class="mt-0.5">
              <ul v-if="classes.length" class="divide-y divide-app-line">
                <li v-for="item in classes" :key="item.course.uuid" class="grid gap-x-8 gap-y-1 py-2.5" :class="canChangeClass ? 'md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_4.5rem_auto]' : 'md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_4.5rem]'">
                  <span class="min-w-0 break-words"><span class="block font-medium">{{ className(item.course, item.code) }}</span><span class="block text-app-muted">{{ [item.course.code, item.teacher ?? 'No teacher yet'].join(', ') }}</span></span>
                  <EnrollmentTimes :schedules="item.schedules" />
                  <span class="tabular-nums md:text-right">{{ counted(item.course.units, 'unit', 'units') }}</span>
                  <button v-if="canChangeClass" type="button" class="app-button justify-self-start max-md:mt-1" :aria-label="`Change class of ${item.course.title}`" @click="$emit('changeClass', item)">Change class</button>
                </li>
              </ul>
              <span v-else class="italic text-app-muted">Not filled in</span>
            </dd>
          </div>
          <div v-if="enrollment.problems?.length" class="min-w-0 sm:col-span-full xl:col-span-2">
            <dt class="text-app-muted">{{ enrollment.override_reason ? 'Problems that were allowed' : 'Problems' }}</dt>
            <dd class="mt-0.5"><ul class="space-y-1.5"><li v-for="problem in enrollment.problems" :key="problem.kind + problem.text" class="break-words font-medium">{{ problem.text }}</li></ul></dd>
          </div>
          <div v-if="enrollment.override_reason" class="min-w-0 sm:col-span-full xl:col-span-2">
            <!-- Once they are enrolled, the problems themselves aren't there anymore. -->
            <dt class="text-app-muted">{{ enrollment.problems?.length ? 'Reason' : 'Why problems with the subjects were allowed' }}</dt>
            <dd class="mt-0.5 whitespace-pre-line break-words font-medium">{{ enrollment.override_reason }}</dd>
          </div>
        </template>
      </dl>

      <template v-else>
        <AppAlert :message="message" class="mb-3 mt-2" />
        <ul v-if="hasDocuments" class="divide-y divide-app-line text-sm">
          <li v-for="item in enrollment.documents" :key="item.id" class="flex items-center gap-4 py-2">
            <div class="min-w-0 flex-1">
              <p class="break-words font-medium">{{ item.title }}</p>
              <p class="break-words text-app-muted">{{ item.name }}, {{ fileSize(item.size_bytes) }}</p>
            </div>
            <button type="button" class="app-button shrink-0" :disabled="saving" :aria-label="`Download ${item.title}`" @click="download(item)">Download</button>
          </li>
          <li v-for="item in enrollment.to_follow" :key="`follow ${item.title}`" class="py-2">
            <p class="break-words font-medium">{{ item.title }}</p>
            <p :class="item.due_on < today ? 'font-medium text-app-danger' : 'text-app-muted'">To follow, {{ item.due_on < today ? 'overdue since' : 'due' }} {{ day(item.due_on) }}</p>
          </li>
          <li v-for="title in missing" :key="`missing ${title}`" class="py-2">
            <p class="break-words font-medium">{{ title }}</p>
            <p class="font-medium text-app-danger">Missing</p>
          </li>
        </ul>
        <p v-else class="text-sm italic text-app-muted">None</p>
      </template>
    </section>
  </div>
</template>
