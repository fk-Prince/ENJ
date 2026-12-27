<script setup lang="ts">
import logo from '~/assets/images/enj-logo.png';

/** In the admin area it has the way back to the eLMS instead of the menu button. */
const props = defineProps<{ area?: 'admin' }>();
defineEmits<{ openMenu: [] }>();

const route = useRoute();
const theme = useAppTheme();
const search = ref(String(route.query.q ?? ''));
const user = useUser();
/** The search and the calendar are about courses. */
const showsCourses = computed(() => !props.area && hasCourses(user.value?.role));

// The numbers stay up to date while the page is open.
const CHECK_EVERY_MS = 60_000;
const { data: inbox, refresh, unread, unreadMessages } = useInbox();
const total = computed(() => unread.value + unreadMessages.value);
watch(total, (now, before) => {
  if (now > before && inbox.value && user.value?.settings?.display.notification_sound) playDing();
});
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
  timer = setInterval(() => {
    if (!document.hidden) void refresh();
  }, CHECK_EVERY_MS);
});
onBeforeUnmount(() => clearInterval(timer));

/** Where the logo goes to, and the name next to it. */
const place = computed(() => {
  const me = user.value;
  return { to: me?.role === 'school_cashier' ? homePath(me.role) : '/admin', name: 'Admin', detail: me ? branchesLabel(me) : '' };
});

watch(() => route.query.q, (q) => {
  search.value = String(q ?? '');
});

const runSearch = () => {
  const q = search.value.trim();
  return navigateTo({ path: '/home', query: q ? { q } : {}, hash: q ? '#courses' : '' });
};
</script>

<template>
  <header class="flex flex-wrap items-center gap-x-1 gap-y-3 px-4 py-4 sm:px-7">
    <template v-if="area">
      <NuxtLink to="/home" class="app-button mr-2 gap-2 max-sm:!px-3" aria-label="Back to the eLMS"><AppIcon name="left" class="!size-3.5" /><span class="max-sm:sr-only">eLMS</span></NuxtLink>
      <NuxtLink :to="place.to" class="flex min-w-0 items-center gap-3 rounded-lg">
        <img :src="logo" alt="" width="308" height="301" class="h-11 w-auto max-sm:hidden" />
        <span class="min-w-0">
          <span class="block font-semibold leading-tight sm:text-lg">{{ place.name }}</span>
          <span class="block truncate text-xs text-app-muted max-md:hidden">{{ place.detail }}</span>
        </span>
      </NuxtLink>
      <span class="flex-1" />
    </template>
    <button v-else type="button" class="app-icon-button -ml-2 lg:hidden" aria-label="Open menu" @click="$emit('openMenu')">
      <AppIcon name="menu" class="!size-6" />
    </button>
    <p v-if="!area" class="min-w-0 flex-1 basis-0 text-balance text-xs font-semibold leading-tight sm:text-base xl:text-lg">
      ENJ Universal Skills Development Institute
    </p>

    <form v-if="showsCourses && user?.role !== 'super_admin'" role="search" class="w-full max-lg:order-last lg:mr-2 lg:w-56 xl:w-64" @submit.prevent="runSearch">
      <AppSearch v-model="search" label="Search your courses" placeholder="Search courses" @search="runSearch" />
    </form>

    <button
      type="button"
      class="app-icon-button max-sm:hidden"
      :aria-label="theme === 'dark' ? 'Use light colors' : 'Use dark colors'"
      @click="theme = theme === 'dark' ? 'light' : 'dark'"
    >
      <AppIcon :name="theme === 'dark' ? 'sun' : 'moon'" />
    </button>

    <MessagesMenu />

    <NotificationsMenu />
    <NuxtLink v-if="showsCourses" to="/calendar" class="app-icon-button aria-[current=page]:bg-app-raised max-sm:hidden" aria-label="Calendar"><AppIcon name="calendar" /></NuxtLink>

    <AppAccountMenu :area="area" />
  </header>
</template>
