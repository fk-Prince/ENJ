<script setup lang="ts">
import type { TermEnrollment } from '~/api/types';

definePageMeta({ layout: 'admin' });

const { data: enrollment, error, refresh } = useApi<TermEnrollment>(`/api/term-enrollments/${useRoute().params.uuid}`, false);
const { isFresh, reload } = useFresh(refresh, error);
useSeoMeta({ title: () => `${enrollment.value?.name ? `Enroll ${enrollment.value.name}` : 'Enroll a student'} | ENJ Universal Skills Development Institute` });
</script>

<template>
  <EnrollmentWizard v-if="enrollment && isFresh && enrollment.can_change" :enrollment="enrollment" />
  <div v-else>
    <h1 class="flex min-h-11 items-center text-2xl font-semibold">Enroll a student</h1>
    <AppLoad :data="isFresh && enrollment" :error="error" what="this enrollment" class="mt-2" @retry="reload()">
      <template v-if="enrollment">
        <p role="alert" class="mt-2 text-pretty text-app-muted">The enrollment of {{ enrollment.name || 'this student' }} was {{ enrollment.status === 'pending' ? 'submitted' : enrollment.status }} already, so it can't be changed here.<template v-if="enrollment.status !== 'enrolled'"> Return it for correction to change it.</template></p>
        <NuxtLink :to="enrollmentPath(enrollment.uuid)" class="inline-flex min-h-11 items-center font-medium text-app-link underline underline-offset-4">Open the enrollment</NuxtLink>
      </template>
    </AppLoad>
    <NuxtLink v-if="error" to="/admin/enrollment" class="inline-flex min-h-11 items-center font-medium text-app-link underline underline-offset-4">Go to Enrollment</NuxtLink>
  </div>
</template>
