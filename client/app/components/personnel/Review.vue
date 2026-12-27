<script setup lang="ts">
import type { User } from '~/api/types';

const props = defineProps<{
  form: PersonnelFormData;
  certificates: CertificateRow[];
  documents: DocumentRow[];
  person?: User;
  photoUrl?: string | null;
  branches: string[];
  programs: string[];
}>();
defineEmits<{ edit: [step: number] }>();

const today = useToday();
const day = (date: string) => date && formatDate(date, { month: 'long', day: 'numeric', year: 'numeric' });
const isPast = (date?: string) => !!date && date < today.value;
const steps = computed(() => personnelSteps(props.form.role));
const isTeacher = computed(() => props.form.role === 'teacher');

/** Per step, what was filled in. */
const sections = computed<{ label: string; value: string }[][]>(() => {
  const { form } = props;
  return [
    [
      { label: 'Account type', value: roleLabel(form.role) },
      { label: 'Schools', value: needsSchool(form.role) ? props.branches.join(', ') : 'All schools' },
      { label: 'Name', value: [form.first_name, form.middle_name, form.last_name, form.suffix].filter(Boolean).join(' ') },
      { label: 'School email', value: form.email },
      { label: 'User ID', value: form.login_id },
      { label: 'Date of birth', value: day(form.birth_date) },
      ...(props.person ? [{ label: 'Active', value: form.is_active ? 'Yes' : "No, they can't log in" }] : []),
      ...(form.password ? [{ label: 'Password', value: 'New password' }] : []),
    ],
    [
      { label: 'Mobile number', value: showPhone(form.phone) },
      { label: 'Current address', value: addressText(form.current_address) },
      { label: 'Permanent address', value: !form.same_address ? addressText(form.permanent_address) : addressText(form.current_address) && 'Same as the current address' },
      { label: 'Emergency contact', value: [form.emergency_name, form.emergency_relationship].filter(Boolean).join(', ') },
      { label: 'Phone number of the emergency contact', value: showPhone(form.emergency_phone) },
    ],
    [
      ...(isTeacher.value
        ? [{ label: 'Employment type', value: EMPLOYMENT_TYPES.find(({ value }) => value === form.employment_type)?.label ?? '' }]
        : [{ label: 'Job title', value: form.position }]),
      { label: 'Date hired', value: day(form.hired_on) },
      ...(isTeacher.value ? [{ label: 'Programs they teach', value: props.programs.join(', ') }] : []),
    ],
    isTeacher.value ? [
      { label: 'Highest education', value: EDUCATIONS.find(({ value }) => value === form.education)?.label ?? '' },
      { label: 'Specialization', value: form.specialization },
    ] : [],
  ];
});
</script>

<template>
  <div class="divide-y divide-app-line">
    <section v-for="(rows, index) in sections" :key="index" :aria-labelledby="`review-${index}`" class="py-6 first:pt-0 last:pb-0">
      <div class="flex items-center justify-between gap-4">
        <h3 :id="`review-${index}`" class="font-semibold">{{ steps[index]!.title }}</h3>
        <button type="button" class="min-h-11 px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline" :aria-label="`Edit ${steps[index]!.title.toLowerCase()}`" @click="$emit('edit', index + 1)">Edit</button>
      </div>
      <dl class="mt-2 grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
        <div v-for="row in rows" :key="row.label" class="min-w-0">
          <dt class="text-app-muted">{{ row.label }}</dt>
          <dd class="mt-0.5 break-words" :class="row.value ? 'font-medium' : 'italic text-app-muted'">{{ row.value || 'Not filled in' }}</dd>
        </div>
        <div v-if="index === 0">
          <dt class="text-app-muted">Photo</dt>
          <dd class="mt-1"><img v-if="photoUrl" :src="photoUrl" alt="Photo of this person" class="size-14 rounded-full object-cover" /><span v-else class="italic text-app-muted">Not filled in</span></dd>
        </div>
        <template v-if="index === 3">
          <div v-if="isTeacher" class="sm:col-span-full">
            <dt class="text-app-muted">Certificates</dt>
            <dd class="mt-0.5">
              <ul v-if="certificates.length" class="space-y-1.5">
                <li v-for="row in certificates" :key="row.key" class="break-words"><span class="font-medium">{{ [row.type, row.title].filter(Boolean).join(', ') || 'Not filled in yet' }}</span><span class="text-app-muted"><template v-if="row.number">, number {{ row.number }}</template><template v-if="row.expires_on">, expires {{ day(row.expires_on) }}</template></span><span v-if="isPast(row.expires_on)" class="ml-2 font-medium text-app-danger">Expired</span></li>
              </ul>
              <span v-else class="italic text-app-muted">None</span>
            </dd>
          </div>
          <div class="sm:col-span-full">
            <dt class="text-app-muted" :class="isTeacher ? '' : 'sr-only'">Documents</dt>
            <dd class="mt-0.5">
              <ul v-if="documents.length" class="space-y-1.5">
                <li v-for="row in documents" :key="row.key" class="break-words"><span class="font-medium">{{ row.title || 'No type yet' }}</span><span class="text-app-muted">, {{ row.old?.name ?? row.file?.name ?? 'no file yet' }}<template v-if="row.expires_on">, expires {{ day(row.expires_on) }}</template></span><span v-if="isPast(row.expires_on)" class="ml-2 font-medium text-app-danger">Expired</span></li>
              </ul>
              <span v-else class="italic text-app-muted">None</span>
            </dd>
          </div>
        </template>
      </dl>
    </section>
  </div>
</template>
