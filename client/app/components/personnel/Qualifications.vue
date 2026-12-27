<script setup lang="ts">
const form = defineModel<PersonnelFormData>('form', { required: true });
const certificates = defineModel<CertificateRow[]>('certificates', { required: true });
const documents = defineModel<DocumentRow[]>('documents', { required: true });
defineProps<{ errors: Record<string, string>; documentsUrl?: string }>();

const EDUCATION = [{ value: '' as const, label: 'Not chosen' }, ...EDUCATIONS];
</script>

<template>
  <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
    <template v-if="form.role === 'teacher'">
      <AppCombobox v-model="form.education" label="Highest education" :items="EDUCATION" :error="errors.education" />
      <AppInput v-model="form.specialization" label="Specialization" :maxlength="150" autocomplete="off" placeholder="Food and beverage" :error="errors.specialization" />
      <PersonnelCertificates v-model="certificates" :errors="errors" class="border-t border-app-line pt-6 sm:col-span-full" />
    </template>
    <AppDocuments v-model="documents" :types="PERSONNEL_DOCUMENTS" opened-by="admins" :url="documentsUrl" :errors="errors" class="sm:col-span-full" :class="form.role === 'teacher' ? 'border-t border-app-line pt-6' : ''" />
  </div>
</template>
