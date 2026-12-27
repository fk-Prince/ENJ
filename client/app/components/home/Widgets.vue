<script setup lang="ts">
const user = useUser();
</script>

<template>
  <div v-if="isOfficeRole(user?.role)" class="grid items-stretch gap-5 sm:[&>*]:min-h-[15rem]" :class="isAdminRole(user?.role) ? 'lg:grid-cols-3' : 'sm:grid-cols-2'">
    <HomeNews />
    <HomeGroups />
    <HomeAwards v-if="isAdminRole(user?.role)" />
  </div>
  <HomeNews v-else-if="user?.role === 'school_cashier'" />
  <!-- Two columns that end where they end, so a short list doesn't leave an empty box beside a long one. -->
  <div v-else class="grid grid-cols-[minmax(0,1fr)] items-start gap-5 sm:grid-cols-2">
    <div class="min-w-0 space-y-5">
      <HomeNews />
      <template v-if="user?.role === 'student'">
        <HomeGroups />
        <HomeAwards />
      </template>
    </div>
    <HomeMastery v-if="user?.role === 'student'" />
    <HomeGroups v-else />
  </div>
</template>
