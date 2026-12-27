<script setup lang="ts">
/** The person who is logged in, with the links to their profile and settings, and to log out. */
const props = defineProps<{ area?: 'admin' | 'portal' }>();

const theme = useAppTheme(props.area === 'portal');
const user = useUser();
const { logOut, error } = useLogOut();
const isOpen = ref(false);

const { linkTo } = useSite();
const profileUrl = computed(() => linkTo(userPath(user.value?.uuid)));
const links = computed(() => [
  { label: 'My profile', icon: 'user' as const, to: profileUrl.value },
  ...(user.value?.role === 'student' && !props.area ? [{ label: 'Student portal', icon: 'card' as const, to: linkTo('/portal/home') }] : []),
  ...(!props.area && hasCourses(user.value?.role) ? [{ label: 'Calendar', icon: 'calendar' as const, to: '/calendar', phoneOnly: true }] : []),
  { label: 'Settings', icon: 'settings' as const, to: `${profileUrl.value}?tab=settings` },
]);
// A link inside an open menu doesn't close it by itself.
const closeMenus = () => document.querySelectorAll<HTMLElement>('header [popover]:popover-open').forEach((menu) => menu.hidePopover());
</script>

<template>
  <div v-if="user" class="ml-1">
    <button type="button" class="flex min-h-11 items-center gap-3 rounded-full transition-colors xl:pl-4" :class="area === 'portal' ? 'hover:bg-white/10' : 'hover:bg-app-raised'" popovertarget="account" :aria-label="`Account menu for ${user.name}`">
      <span class="hidden text-sm font-medium xl:inline">{{ user.name }}</span>
      <span class="relative">
        <AppAvatar :person="user" class="size-11 bg-primary-600 text-sm text-white" />
        <span class="absolute -bottom-0.5 -right-1 grid size-5 place-items-center rounded-full border-2 border-app-bg bg-app-raised text-app-ink"><AppIcon name="down" class="!size-2.5 transition-transform duration-200 motion-reduce:transition-none" :class="isOpen ? 'rotate-180' : ''" /></span>
      </span>
    </button>
    <div id="account" popover class="app-popover w-64" @toggle="isOpen = ($event as ToggleEvent).newState === 'open'">
      <p class="px-3 py-2 text-sm">
        <span class="block font-semibold">{{ user.name }}</span>
        <span class="text-app-muted">{{ user.detail }}</span>
      </p>
      <NuxtLink v-for="link in links" :key="link.label" :to="link.to" class="flex min-h-11 items-center gap-3 rounded-lg px-3 text-[0.9375rem] font-medium hover:bg-app-raised" :class="link.phoneOnly ? 'sm:hidden' : ''" @click="closeMenus">
        <AppIcon :name="link.icon" class="text-app-muted" />{{ link.label }}
      </NuxtLink>
      <button type="button" class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-left text-[0.9375rem] font-medium hover:bg-app-raised" :class="area === 'portal' ? '' : 'sm:hidden'" @click="theme = theme === 'dark' ? 'light' : 'dark'">
        <AppIcon :name="theme === 'dark' ? 'sun' : 'moon'" class="text-app-muted" />{{ theme === 'dark' ? 'Light colors' : 'Dark colors' }}
      </button>
      <button type="button" class="mt-1 flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-left text-[0.9375rem] font-medium hover:bg-app-raised" @click="logOut">
        <AppIcon name="logout" class="text-app-muted" />Log out
      </button>
      <p v-if="error" role="alert" class="px-3 py-2 text-sm text-app-danger">{{ error }}</p>
    </div>
  </div>
</template>
