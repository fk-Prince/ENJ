<script setup lang="ts">
import type { Person, Profile } from '~/api/types';

const props = defineProps<{ profile: Profile; isMe: boolean }>();
const emit = defineEmits<{ changed: [] }>();

const me = useUser();
const isStudent = computed(() => props.profile.role === 'student');

type Shown = 'current' | 'completed';
const shown = ref<Shown>('current');
const completed = computed(() => props.profile.courses.filter((course) => course.is_completed));
const current = computed(() => props.profile.courses.filter((course) => !course.is_completed));
const courseTabs = computed<{ id: Shown; label: string; count: number }[]>(() => [
  { id: 'current', label: 'Current', count: current.value.length },
  { id: 'completed', label: 'Completed', count: completed.value.length },
]);
const courses = computed(() => (shown.value === 'completed' ? completed.value : current.value));

const isLoggingOut = ref(false);
const logOut = async () => {
  await apiRequest(`/api/users/${props.profile.uuid}/logout`, 'POST');
  useToast().success(`${props.profile.first_name} is logged out everywhere.`);
};
const isAdding = ref(false);
const removing = ref<Person>();
const added = () => {
  isAdding.value = false;
  useToast().success('Added the parent.');
  emit('changed');
};
const removeParent = async () => {
  await apiRequest(`/api/users/${props.profile.uuid}/guardians/${removing.value!.uuid}`, 'DELETE');
  emit('changed');
};
</script>

<template>
  <div class="grid grid-cols-1 items-start gap-5" :class="profile.can_view_all ? 'lg:grid-cols-[minmax(0,1fr)_21rem]' : ''">
    <div class="grid min-w-0 grid-cols-1 gap-5">
      <section class="app-card sm:p-6">
        <h2 class="font-semibold">About</h2>
        <p v-if="profile.about" class="mt-2 max-w-prose whitespace-pre-line break-words leading-relaxed">{{ profile.about }}</p>
        <p v-else class="mt-2 text-app-muted">{{ isMe ? 'Tell others something about yourself with "Edit profile".' : `${profile.first_name} hasn't written anything yet.` }}</p>
      </section>

      <section v-if="isStudent || profile.role === 'teacher' || profile.courses.length" class="app-card sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h2 class="font-semibold">Courses</h2>
          <AppPillTabs v-if="isStudent && completed.length" v-model="shown" :tabs="courseTabs" label="Courses" panel="profile-courses" class="!bg-app-bg" />
        </div>
        <ul v-if="courses.length" id="profile-courses" class="mt-3 divide-y divide-app-line">
          <li v-for="course in courses" :key="course.uuid" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
            <CourseCover :course="course" class="size-14 rounded-lg" />
            <div class="min-w-0 flex-1 basis-40">
              <NuxtLink v-if="hasCourses(me?.role)" :to="coursePath(course.uuid)" class="break-words font-medium underline-offset-4 hover:underline">{{ course.title }}</NuxtLink>
              <span v-else class="break-words font-medium">{{ course.title }}</span>
              <p class="text-sm text-app-muted">{{ [isStudent ? teacherNames(course.classes) : '', course.classes.map((item) => item.code).join(', ') || course.code].filter(Boolean).join(', ') }}</p>
            </div>
            <div v-if="course.lessons_total" class="w-full sm:w-48"><HomeProgress :done="course.lessons_done ?? 0" :total="course.lessons_total" :label="course.title" /></div>
          </li>
        </ul>
        <p v-else class="mt-2 text-app-muted">{{ profile.can_view_all ? 'No courses yet.' : 'You have no courses together.' }}</p>
      </section>

      <section v-if="profile.groups.length" class="app-card sm:p-6">
        <h2 class="font-semibold">Groups</h2>
        <ul class="mt-2 divide-y divide-app-line">
          <li v-for="group in profile.groups" :key="group.uuid" class="py-3">
            <NuxtLink to="/groups" class="font-medium underline-offset-4 hover:underline">{{ group.name }}</NuxtLink>
            <p v-if="group.description" class="text-sm text-app-muted">{{ group.description }}</p>
          </li>
        </ul>
      </section>
    </div>

    <div v-if="profile.can_view_all" class="grid gap-5">
      <section class="app-card">
        <h2 class="font-semibold">Account</h2>
        <dl class="mt-3 space-y-3 text-sm">
          <div><dt class="text-app-muted">Email address</dt><dd class="break-words font-medium">{{ profile.email }}</dd></div>
          <div v-if="profile.joined_at"><dt class="text-app-muted">Joined</dt><dd class="font-medium">{{ longDate(profile.joined_at) }}</dd></div>
          <div><dt class="text-app-muted">Last log in</dt><dd class="font-medium">{{ profile.last_login_at ? `${longDate(profile.last_login_at)}, ${schoolTime(profile.last_login_at)}` : 'Not yet' }}</dd></div>
        </dl>
        <button v-if="isAdminRole(me?.role) && profile.can_manage && !isMe" type="button" class="app-button mt-4 w-full" @click="isLoggingOut = true">Log out everywhere</button>
      </section>

      <section v-if="isStudent" class="app-card">
        <div class="flex items-center justify-between gap-3">
          <h2 class="font-semibold">Parents</h2>
          <button v-if="profile.can_manage" type="button" class="app-icon-button -my-2 -mr-2" aria-label="Add a parent" @click="isAdding = true"><AppIcon name="plus" /></button>
        </div>
        <ProfilePeople v-if="profile.parents?.length" :people="profile.parents" class="mt-1">
          <template v-if="profile.can_manage" #action="{ person }"><button type="button" class="app-icon-button -mr-2" :aria-label="`Remove ${person.name}`" @click="removing = person"><AppIcon name="trash" class="!size-4" /></button></template>
        </ProfilePeople>
        <p v-else class="mt-2 text-sm text-app-muted">No parents are linked to this account.</p>
      </section>

      <section v-if="profile.children?.length" class="app-card">
        <h2 class="font-semibold">Children</h2>
        <ProfilePeople :people="profile.children" class="mt-1" />
      </section>
    </div>

    <ProfileParentForm v-if="isAdding" :profile="profile" @close="isAdding = false" @saved="added" />
    <AppConfirm v-if="removing" title="Remove parent?" button="Remove" :action="removeParent" @close="removing = undefined">{{ removing.name }} will no longer see the profile of {{ profile.name }}. Their account stays.</AppConfirm>
    <AppConfirm v-if="isLoggingOut" title="Log out everywhere?" button="Log out" :action="logOut" @close="isLoggingOut = false">{{ profile.name }} has to log in again on every device. To keep them out, turn off "Active" in their account.</AppConfirm>
  </div>
</template>
