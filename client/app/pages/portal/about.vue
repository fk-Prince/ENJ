<script setup lang="ts">
/** What ENJ is, and how to reach the school of the student. */
definePageMeta({ layout: 'portal' });
useSeoMeta({ title: 'About | ENJ Universal Skills Development Institute' });
const { enrollments, enrollment, error, refresh } = usePortal();
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-2xl font-semibold leading-tight lg:sr-only">About</h1>
    <PortalCard title="ENJ Universal Skills Development Institute, Inc.">
      <p class="max-w-[75ch] text-pretty px-5 py-4 leading-relaxed">ENJ has been building skills since 2019, with senior high school, college, and TESDA and tech-voc programs. In this portal you find your grades, class schedule, program and balances. Your lessons and assignments are in the eLMS.</p>
    </PortalCard>
    <AppLoad :data="enrollments" :error="error" what="your school" @retry="refresh()">
      <PortalCard v-if="enrollment" title="Your school" :detail="enrollment.school.name">
        <dl class="grid gap-x-8 gap-y-4 px-5 py-4 text-sm sm:grid-cols-3">
          <div><dt class="text-app-muted">Address</dt><dd class="mt-0.5 break-words font-medium">{{ addressText(enrollment.school) || 'Not filled in yet' }}</dd></div>
          <div><dt class="text-app-muted">Phone</dt><dd class="mt-0.5 font-medium"><a v-if="enrollment.school.phone" :href="`tel:${enrollment.school.phone}`" class="text-app-link underline underline-offset-4">{{ showPhone(enrollment.school.phone) }}</a><template v-else>Not filled in yet</template></dd></div>
          <div><dt class="text-app-muted">Email</dt><dd class="mt-0.5 break-words font-medium"><a v-if="enrollment.school.email" :href="`mailto:${enrollment.school.email}`" class="text-app-link underline underline-offset-4">{{ enrollment.school.email }}</a><template v-else>Not filled in yet</template></dd></div>
        </dl>
      </PortalCard>
    </AppLoad>
  </div>
</template>
