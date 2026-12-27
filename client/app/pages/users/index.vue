<script setup lang="ts">
definePageMeta({ layout: 'app' });

const user = useUser();
const role = user.value?.role;
const tabs = userTabsFor(role);
const tab = useTab<{ id: string; label: string }>(tabs ?? [{ id: 'all', label: 'Users' }]);
useSeoMeta({ title: () => `${tab.value.label} | ENJ Universal Skills Development Institute` });

const circle = [
  { title: 'Teachers', url: '/api/teachers', empty: 'Your teachers show here once you are in a course.' },
  { title: 'Friends', url: '/api/friends', empty: 'You have no friends here yet.' },
  { title: 'Parents', url: '/api/parents', empty: 'No parents are linked to your account.' },
];
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">Users</h1>
    <AppPageTabs v-if="tabs" :tabs="tabs" :current="tab.id" label="Users" class="mt-4" />

    <div :key="tab.id" class="mt-7">
      <PeopleAccounts v-if="isOfficeRole(role)" :role="tab.id" />
      <PeopleClasses v-else-if="role === 'teacher'" />
      <p v-else-if="role !== 'student'" class="text-app-muted">There is nobody to show here yet.</p>

      <PeopleFriends v-else-if="tab.id === 'friends'" />
      <PeopleLoaded v-else-if="tab.id === 'teachers'" url="/api/teachers" :empty="circle[0]!.empty" />
      <PeopleLoaded v-else-if="tab.id === 'parents'" url="/api/parents" :empty="circle[2]!.empty" />
      <div v-else class="space-y-9">
        <section v-for="group in circle" :key="group.title">
          <h2 class="mb-3 font-semibold">{{ group.title }}</h2>
          <PeopleLoaded :url="group.url" :empty="group.empty" />
        </section>
      </div>
    </div>
  </div>
</template>
