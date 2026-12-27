<script setup lang="ts">
import type { EnrollmentInfo, TermEnrollment } from '~/api/types';

/** Step 2: who the student is. */
const props = defineProps<{ enrollment: TermEnrollment; errors: Record<string, string> }>();

const start = (info?: EnrollmentInfo | null) => ({
  first_name: info?.first_name ?? '',
  middle_name: info?.middle_name ?? '',
  last_name: info?.last_name ?? '',
  suffix: info?.suffix ?? '',
  birth_date: info?.birth_date ?? '',
  sex: info?.sex ?? '' as 'male' | 'female' | '',
  address: addressForm(info?.address),
  phone: info?.phone ?? '',
  email: info?.email ?? '',
  lrn: info?.lrn ?? '',
  guardian_name: info?.guardian_name ?? '',
  guardian_relationship: info?.guardian_relationship ?? '',
  guardian_phone: info?.guardian_phone ?? '',
});
const form = ref(start(props.enrollment.info));
const before = JSON.stringify(form.value);
const isChanged = computed(() => JSON.stringify(form.value) !== before);

const SEXES = [{ value: 'male' as const, label: 'Male' }, { value: 'female' as const, label: 'Female' }];
const today = useToday();
const isSeniorHigh = computed(() => props.enrollment.program.level === 'senior_high');
/** Younger than 18 today. */
const isMinor = computed(() => !!form.value.birth_date && form.value.birth_date > `${Number(today.value.slice(0, 4)) - 18}${today.value.slice(4)}`);
/** All or none of it, unless they are a minor. */
const needsGuardian = computed(() => isMinor.value || !!(form.value.guardian_name.trim() || form.value.guardian_relationship.trim() || form.value.guardian_phone));

defineExpose({
  isChanged,
  save: async () => {
    const { lrn, ...fields } = form.value;
    const { data } = await apiRequest<{ data: TermEnrollment }>(`/api/term-enrollments/${props.enrollment.uuid}/student`, 'PUT', { ...fields, ...(isSeniorHigh.value ? { lrn } : {}) });
    return data;
  },
});
const id = useId();
</script>

<template>
  <div class="space-y-6">
    <div role="group" :aria-labelledby="`${id}-name`">
      <h3 :id="`${id}-name`" class="font-semibold">Name</h3>
      <div class="mt-4 grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-4">
        <AppInput v-model="form.first_name" label="First name" required :maxlength="100" autocomplete="off" :error="errors.first_name" />
        <AppInput v-model="form.middle_name" label="Middle name" :maxlength="100" autocomplete="off" :error="errors.middle_name" />
        <AppInput v-model="form.last_name" label="Last name" required :maxlength="100" autocomplete="off" :error="errors.last_name" />
        <AppInput v-model="form.suffix" label="Suffix" :maxlength="10" placeholder="Jr., III" autocomplete="off" :error="errors.suffix" />
      </div>
    </div>
    <div role="group" :aria-labelledby="`${id}-birth`" class="border-t border-app-line pt-6">
      <h3 :id="`${id}-birth`" class="font-semibold">Birth and sex</h3>
      <div class="mt-4 grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-4">
        <AppInput v-model="form.birth_date" label="Date of birth" required type="date" min="1900-01-02" :max="addDays(today, -1)" :error="errors.birth_date" />
        <AppCombobox v-model="form.sex" label="Sex" required :items="SEXES" :error="errors.sex" />
        <AppInput v-if="isSeniorHigh" v-model="form.lrn" label="LRN (Learner Reference Number)" :maxlength="12" inputmode="numeric" autocomplete="off" placeholder="12 digits" :error="errors.lrn" class="sm:col-span-2" />
      </div>
    </div>
    <div role="group" :aria-labelledby="`${id}-contact`" class="border-t border-app-line pt-6">
      <h3 :id="`${id}-contact`" class="font-semibold">Contact</h3>
      <div class="mt-4 grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
        <AppPhoneInput v-model="form.phone" label="Mobile number" required :error="errors.phone" />
        <AppInput v-model="form.email" label="Personal email" type="email" :maxlength="255" autocomplete="off" :error="errors.email" />
      </div>
    </div>
    <div role="group" :aria-labelledby="`${id}-address`" class="border-t border-app-line pt-6">
      <h3 :id="`${id}-address`" class="font-semibold">Address</h3>
      <AppAddress v-model="form.address" :errors="errors" prefix="address." class="mt-4 sm:grid-cols-2 xl:grid-cols-3 [&>:last-child]:xl:col-span-2" />
      <p v-if="errors.address" role="alert" class="mt-1.5 text-xs text-app-danger">{{ errors.address }}</p>
    </div>
    <div role="group" :aria-labelledby="`${id}-guardian`" class="border-t border-app-line pt-6">
      <h3 :id="`${id}-guardian`" class="font-semibold">Guardian <span v-if="!needsGuardian" class="font-normal text-app-muted">(optional)</span></h3>
      <p role="status" class="text-sm text-app-muted" :class="isMinor ? 'mt-1' : ''">{{ isMinor ? 'Required, because the student is younger than 18.' : '' }}</p>
      <div class="mt-4 grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
        <AppInput v-model="form.guardian_name" label="Name" :required="needsGuardian" :maxlength="150" autocomplete="off" :error="errors.guardian_name" />
        <AppInput v-model="form.guardian_relationship" label="Relationship" :required="needsGuardian" :maxlength="50" autocomplete="off" placeholder="Mother, uncle" :error="errors.guardian_relationship" />
        <AppPhoneInput v-model="form.guardian_phone" label="Phone number" :required="needsGuardian" :error="errors.guardian_phone" />
      </div>
    </div>
  </div>
</template>
