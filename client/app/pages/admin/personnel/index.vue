<script setup lang="ts">
definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Personnel | ENJ Universal Skills Development Institute' });

const user = useUser();
/** School admins only have teachers here, so they get no tabs. */
const roles = computed(() => PERSONNEL_ROLES.filter((role) => canManageAccount(user.value?.role, role)));
</script>

<template>
  <div>
    <h1 class="mb-5 flex min-h-11 items-center text-2xl font-semibold">Personnel</h1>
    <PeopleAccounts :roles="roles" />
  </div>
</template>
