<script setup lang="ts">
const form = defineModel<SchoolFormData>('form', { required: true });
const documents = defineModel<DocumentRow[]>('documents', { required: true });
defineProps<{ errors: Record<string, string>; documentsUrl?: string }>();
</script>

<template>
  <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
    <AppInput v-model="form.deped_school_id" label="DepEd School ID" :maxlength="6" inputmode="numeric" autocomplete="off" :error="errors.deped_school_id" class="sm:col-span-full sm:max-w-[calc(50%-1rem)] xl:col-span-1 xl:max-w-none" />
    <AppInput v-model="form.permit_number" label="Permit number" :maxlength="50" autocomplete="off" :error="errors.permit_number" />
    <AppInput v-model="form.permit_expires_on" label="Permit expiry date" type="date" :error="errors.permit_expires_on" />
    <AppDocuments v-model="documents" :types="SCHOOL_DOCUMENTS" :url="documentsUrl" :errors="errors" class="border-t border-app-line pt-6 sm:col-span-full" />
  </div>
</template>
