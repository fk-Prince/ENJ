<script setup lang="ts">
import type { Profile, User } from '~/api/types';

definePageMeta({ layout: 'app' });

const me = useUser();
const uuid = String(useRoute().params.uuid);
const url = `/api/profiles/${uuid}`;
const { data: profile, error, refresh } = useApi<Profile>(url);

const isMe = computed(() => isSameId(me.value?.uuid, uuid));
const canManage = computed(() => !!profile.value?.can_manage);
useSeoMeta({ title: () => `${profile.value?.name ?? 'Profile'} | ENJ Universal Skills Development Institute` });

const { unread, unreadMessages } = useInbox();
const tabs = computed(() => [
  { id: 'profile', label: 'Profile' },
  ...(isMe.value && isEmployeeRole(me.value?.role) ? [{ id: 'id', label: 'My ID' }] : []),
  ...(profile.value?.role === 'student' && profile.value.can_view_all ? [{ id: 'awards', label: 'Awards' }] : []),
  ...(profile.value?.can_view_portfolio ? [{ id: 'portfolio', label: 'Portfolio' }] : []),
  ...(profile.value?.can_view_photos ? [{ id: 'photos', label: 'Photos' }] : []),
  ...(profile.value?.can_view_friends ? [{ id: 'friends', label: 'Friends' }] : []),
  ...(isMe.value ? [
    { id: 'messages', label: 'Messages', count: unreadMessages.value },
    { id: 'notifications', label: 'Notifications', count: unread.value },
    { id: 'settings', label: 'Settings' },
    { id: 'privacy', label: 'Privacy' },
  ] : []),
]);
const tab = useTab(tabs);

// The office edits the whole account of the people they manage, everyone else only their own photo and text.
const account = ref<User>();
const isEditing = ref(false);
const problem = ref('');
const edit = async () => {
  problem.value = '';
  if (!canManage.value) {
    isEditing.value = true;
    return;
  }
  if (profile.value && isEmployeeRole(profile.value.role)) {
    await navigateTo(personnelPath(profile.value.uuid, 'edit'));
    return;
  }
  try {
    account.value = (await apiRequest<{ data: User }>(`/api/users/${uuid}`)).data;
  } catch (failure) {
    problem.value = errorText(failure);
  }
};
const saved = async (person: User) => {
  account.value = undefined;
  isEditing.value = false;
  if (isMe.value && me.value) me.value = { ...me.value, ...person };
  useToast().success('Saved the profile.');
  await refresh();
};
// Online or offline can change while you look.
const CHECK_EVERY_MS = 60_000;
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
  if (!isMe.value) timer = setInterval(checkOnline, CHECK_EVERY_MS);
});
onBeforeUnmount(() => clearInterval(timer));
const checkOnline = async () => {
  if (document.hidden || !profile.value) return;
  try {
    const { is_online } = (await apiRequest<{ data: Profile }>(url)).data;
    if (profile.value) profile.value = { ...profile.value, is_online };
  } catch {
    // Tries again in a minute.
  }
};
const isWriting = ref(false);
const card = useTemplateRef('card');
</script>

<template>
  <AppLoad :data="profile" :error="error" what="this profile" @retry="refresh()">
    <template v-if="profile">
      <header class="flex flex-col items-center gap-x-7 gap-y-5 rounded-2xl bg-secondary-800 px-5 py-7 text-center text-white sm:flex-row sm:px-8 sm:text-left">
        <span class="relative">
          <AppAvatar :person="profile" class="size-28 bg-primary-600 text-3xl ring-4 ring-white/15 sm:size-32" />
          <span class="absolute bottom-1.5 right-1.5 size-5 rounded-full ring-4 ring-secondary-800" :class="profile.is_online ? 'bg-primary-300' : 'border-[3px] border-secondary-300 bg-secondary-800'" aria-hidden="true" />
        </span>
        <div class="min-w-0 max-w-full flex-1">
          <h1 class="text-balance break-words text-2xl font-semibold sm:text-3xl">{{ profile.name }}</h1>
          <p class="mt-1.5 text-white/80">{{ [profile.detail, profile.student_number, profile.schools && isEmployeeRole(profile.role) ? branchesLabel({ role: profile.role, schools: profile.schools }) : profile.school?.name].filter(Boolean).join(', ') }}</p>
          <p class="mt-1.5 flex items-center justify-center gap-2 text-sm font-medium sm:justify-start"><span class="size-2.5 rounded-full" :class="profile.is_online ? 'bg-primary-300' : 'border-2 border-secondary-300'" aria-hidden="true" />{{ profile.is_online ? 'Online' : 'Offline' }}</p>
          <p v-if="profile.is_active === false" class="mt-2 inline-block rounded-full bg-white/15 px-3 py-1 text-sm">Inactive, can't log in</p>
          <ul v-if="Object.keys(profile.social).length" class="mt-2 flex flex-wrap justify-center gap-x-5 text-sm sm:justify-start">
            <li v-for="site in socialSites.filter((item) => profile!.social[item.id])" :key="site.id">
              <a :href="`https://${site.address}${profile.social[site.id]}`" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center font-medium underline-offset-4 hover:underline">{{ site.label }}</a>
            </li>
          </ul>
        </div>
        <div class="flex flex-wrap justify-center gap-3">
          <button v-if="!isMe" type="button" class="pill-light gap-2 !px-5" @click="isWriting = true"><AppIcon name="mail" class="!size-4" />Message</button>
          <button v-if="isMe || canManage" type="button" class="pill-light gap-2 !px-5" @click="edit"><AppIcon name="edit" class="!size-4" />Edit profile</button>
        </div>
      </header>
      <AppAlert :message="problem" class="mt-4" />

      <AppPageTabs v-if="tabs.length > 1" :tabs="tabs" :current="tab.id" label="Profile" class="mt-5" />

      <div :key="tab.id" class="mt-7">
        <ProfileOverview v-if="tab.id === 'profile'" :profile="profile" :is-me="isMe" @changed="refresh()" />
        <section v-else-if="tab.id === 'id' && me" aria-label="My ID" class="flex flex-col items-center gap-5 sm:items-start">
          <PersonnelIdCard :person="me" />
          <button type="button" class="pill-primary gap-2 !px-5" @click="card?.print()"><AppIcon name="print" class="!size-4" />Print</button>
          <AppPaper ref="card"><div class="p-[15mm]"><PersonnelIdCard :person="me" class="!w-[54mm] !max-w-none" /></div></AppPaper>
        </section>
        <ProfileAwards v-else-if="tab.id === 'awards'" :awards="profile.awards ?? []" :is-me="isMe" />
        <ProfilePortfolio v-else-if="tab.id === 'portfolio'" :uuid="uuid" :is-me="isMe" :can-remove="isMe || (canManage && isAdminRole(me?.role))" />
        <ProfilePhotos v-else-if="tab.id === 'photos'" :uuid="uuid" :is-me="isMe" :can-remove="isMe || (canManage && isAdminRole(me?.role))" />
        <PeopleFriends v-else-if="tab.id === 'friends' && isMe" />
        <PeopleLoaded v-else-if="tab.id === 'friends'" :url="`${url}/friends`" :empty="`${profile.first_name} has no friends here yet.`" />
        <MessagesBox v-else-if="tab.id === 'messages'" />
        <ProfileNotifications v-else-if="tab.id === 'notifications'" />
        <ProfileSettings v-else-if="tab.id === 'settings'" />
        <ProfilePrivacy v-else-if="tab.id === 'privacy'" />
      </div>

      <PeopleForm v-if="account" :person="account" @close="account = undefined" @saved="saved" />
      <ProfileForm v-if="isEditing" :profile="profile" @close="isEditing = false" @saved="saved" />
      <MessagesForm v-if="isWriting" :to="profile" @close="isWriting = false" />
    </template>
  </AppLoad>
</template>
