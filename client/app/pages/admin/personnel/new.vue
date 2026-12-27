<script setup lang="ts">
import type { Role } from '~/api/types';

definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Add employee | ENJ Universal Skills Development Institute' });

const me = useUser();
const canAdd = computed(() => personnelRolesFor(me.value?.role).length > 0);
const role = String(useRoute().query.role ?? '') as Role;
</script>

<template>
  <PersonnelWizard v-if="canAdd" :role="role" />
  <div v-else>
    <h1 class="flex min-h-11 items-center text-2xl font-semibold">Add employee</h1>
    <p role="alert" class="mt-2 text-app-muted">Only administrators can add employees. Ask one of them to do it.</p>
  </div>
</template>
