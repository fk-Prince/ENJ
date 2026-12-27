<script setup lang="ts">
import enjLogo from '~/assets/images/enj-logo.png';

const props = defineProps<{ form: SchoolFormData; documents: DocumentRow[]; /** Their own logo. */ logoUrl?: string | null }>();
defineEmits<{ edit: [step: number] }>();

const today = useToday();
const day = (date: string) => formatDate(date, { month: 'long', day: 'numeric', year: 'numeric' });
const isPast = (date?: string) => !!date && date < today.value;
const LABELS = { owned: 'Owned', leased: 'Leased', '': '' };

/** Per step, what was filled in. "warn" is for papers that aren't valid anymore. */
const sections = computed<{ label: string; value: string | number; warn?: boolean }[][]>(() => {
  const { form } = props;
  return [
    [
      { label: 'School name', value: form.name },
      { label: 'School code', value: form.code },
      { label: 'Status', value: SCHOOL_STATUSES.find(({ value }) => value === form.status)?.label ?? '' },
      { label: 'Levels offered', value: SCHOOL_LEVELS.filter(({ value }) => form.levels.includes(value)).map(({ label }) => label).join(', ') },
    ],
    [
      { label: 'Address', value: addressText(form) },
      { label: 'Pin on the map', value: form.latitude === null ? '' : 'Placed' },
      { label: 'Phone number', value: showPhone(form.phone) },
      { label: 'Email', value: form.email },
      { label: 'Branch head', value: form.head_name },
    ],
    [
      { label: 'Floors', value: form.floors_count },
      { label: 'Size', value: form.floor_area && `${Number(form.floor_area).toLocaleString('en-US')} square meters` },
      { label: 'Classrooms', value: form.rooms_count },
      { label: 'Maximum students', value: form.capacity && Number(form.capacity).toLocaleString('en-US') },
      { label: 'Building', value: LABELS[form.building] },
      ...(form.building === 'leased' ? [{ label: 'Lease ends on', value: form.lease_ends_on && day(form.lease_ends_on), warn: isPast(form.lease_ends_on) }] : []),
    ],
    [
      { label: 'DepEd School ID', value: form.deped_school_id },
      { label: 'Permit number', value: form.permit_number },
      { label: 'Permit expiry date', value: form.permit_expires_on && day(form.permit_expires_on), warn: isPast(form.permit_expires_on) },
    ],
  ];
});
const logo = computed(() => (props.form.uses_enj_logo ? enjLogo : props.logoUrl));
</script>

<template>
  <div class="divide-y divide-app-line">
    <section v-for="(rows, index) in sections" :key="index" :aria-labelledby="`review-${index}`" class="py-6 first:pt-0 last:pb-0">
      <div class="flex items-center justify-between gap-4">
        <h3 :id="`review-${index}`" class="font-semibold">{{ SCHOOL_STEPS[index]!.title }}</h3>
        <button type="button" class="min-h-11 px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline" :aria-label="`Edit ${SCHOOL_STEPS[index]!.title.toLowerCase()}`" @click="$emit('edit', index + 1)">Edit</button>
      </div>
      <dl class="mt-2 grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
        <div v-for="row in rows" :key="row.label" class="min-w-0">
          <dt class="text-app-muted">{{ row.label }}</dt>
          <dd class="mt-0.5 break-words" :class="row.value ? 'font-medium' : 'italic text-app-muted'">{{ row.value || 'Not filled in' }}<span v-if="row.warn" class="ml-2 text-app-danger">Expired</span></dd>
        </div>
        <div v-if="index === 0">
          <dt class="text-app-muted">Logo</dt>
          <dd class="mt-1"><img v-if="logo" :src="logo" :alt="form.uses_enj_logo ? 'ENJ logo' : 'Logo of the school'" class="h-14 w-14 object-contain" /><span v-else class="italic text-app-muted">Not filled in</span></dd>
        </div>
        <div v-if="index === 3" class="sm:col-span-full">
          <dt class="text-app-muted">Documents</dt>
          <dd class="mt-0.5">
            <ul v-if="documents.length" class="space-y-1.5">
              <li v-for="row in documents" :key="row.key" class="break-words"><span class="font-medium">{{ row.title || 'No type yet' }}</span><span class="text-app-muted">, {{ row.old?.name ?? row.file?.name ?? 'no file yet' }}<template v-if="row.expires_on">, expires {{ day(row.expires_on) }}</template></span><span v-if="isPast(row.expires_on)" class="ml-2 font-medium text-app-danger">Expired</span></li>
            </ul>
            <span v-else class="italic text-app-muted">None</span>
          </dd>
        </div>
      </dl>
    </section>
  </div>
</template>
