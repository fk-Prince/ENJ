<script setup lang="ts">
/** The bell in the top bar: the latest notifications, each with who it is from. */
const user = useUser();
const { data, error, refresh, unread } = useInbox();
const latest = computed(() => data.value?.data.slice(0, 8) ?? []);
const page = (tab: string) => ({ path: userPath(user.value?.uuid), query: { tab } });

const menu = ref<HTMLElement>();
const close = () => menu.value?.hidePopover();
const { saving, message, submit } = useForm();
const run = async (action: () => Promise<unknown>) => {
  await submit(action);
  await refresh();
};
const markAllRead = () => run(() => apiRequest('/api/notifications/read', 'POST'));
const remove = (uuid: string) => run(() => apiRequest('/api/notifications', 'DELETE', { uuids: [uuid] }));
</script>

<template>
  <button type="button" class="app-icon-button relative" popovertarget="notifications" :aria-label="unread ? `Notifications, ${unread} new` : 'Notifications'">
    <AppIcon name="bell" />
    <span v-if="unread" class="absolute right-1 top-1 grid size-[1.125rem] place-items-center rounded-full bg-accent-500 text-xs font-semibold text-secondary-900">{{ unread > 9 ? '9+' : unread }}</span>
  </button>
  <div id="notifications" ref="menu" popover class="app-popover w-[min(24rem,calc(100vw-2rem))]">
    <h2 class="px-3 pb-1 pt-2 font-semibold">Notifications</h2>
    <p v-if="message" role="alert" class="px-3 py-1 text-sm text-app-danger">{{ message }}</p>
    <AppLoad :data="data" :error="error" what="notifications" class="px-3" @retry="refresh()">
      <p v-if="!latest.length" class="px-3 pb-3 pt-1 text-sm text-app-muted">Nothing new. We'll tell you here when something happens in your courses.</p>
      <ul v-else class="max-h-[min(24rem,60dvh)] divide-y divide-app-line overflow-y-auto">
        <li v-for="item in latest" :key="item.uuid" class="flex items-center gap-3 py-2.5 pl-3 text-sm">
          <NotificationsLine :item="item" />
          <button type="button" class="app-icon-button" :aria-label="`Remove: ${item.text}`" :disabled="saving" @click="remove(item.uuid)"><AppIcon name="close" class="!size-4" /></button>
        </li>
      </ul>
    </AppLoad>
    <div class="mt-1 flex items-center gap-1 border-t border-app-line pt-1 text-sm font-medium text-app-link">
      <NuxtLink :to="page('notifications')" class="flex min-h-11 items-center rounded-lg px-3 hover:bg-app-raised" @click="close">See all</NuxtLink>
      <button v-if="unread" type="button" class="flex min-h-11 items-center gap-2 rounded-lg px-3 hover:bg-app-raised" :disabled="saving" @click="markAllRead"><AppIcon name="check" class="!size-4" />Mark all read</button>
      <NuxtLink :to="page('settings')" class="app-icon-button ml-auto" aria-label="Notification settings" @click="close"><AppIcon name="settings" class="!size-4" /></NuxtLink>
    </div>
  </div>
</template>
