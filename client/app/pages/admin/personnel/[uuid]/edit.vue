<script setup lang="ts">
import type { User } from '~/api/types';

definePageMeta({ layout: 'admin' });

const me = useUser();
const { data: person, error, refresh } = useApi<User>(`/api/users/${useRoute().params.uuid}`, false);
const { isFresh, reload } = useFresh(refresh, error);
/** Students and parents have their own form. */
const canEdit = computed(() => !!person.value && personnelRolesFor(me.value?.role).some(({ value }) => value === person.value?.role));
useSeoMeta({ title: () => `${person.value ? `Edit ${person.value.name}` : 'Edit employee'} | ENJ Universal Skills Development Institute` });
</script>

<template>
  <PersonnelWizard v-if="person && isFresh && canEdit" :person="person" />
  <div v-else>
    <h1 class="flex min-h-11 items-center text-2xl font-semibold">Edit employee</h1>
    <AppLoad :data="isFresh && person" :error="error" what="this employee" class="mt-2" @retry="reload()">
      <p role="alert" class="mt-2 py-4 text-app-muted">You can't change this account here. It belongs to someone you don't have access to, or it isn't an employee.</p>
    </AppLoad>
    <NuxtLink v-if="error || (isFresh && !canEdit)" to="/admin/personnel" class="inline-flex min-h-11 items-center font-medium text-app-link underline underline-offset-4">Go to Personnel</NuxtLink>
  </div>
</template>
