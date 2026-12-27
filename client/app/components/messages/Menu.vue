<script setup lang="ts">
import type { Message } from '~/api/types';

/** The envelope in the top bar: the latest messages, without leaving the page. */
const user = useUser();
const { unreadMessages } = useInbox();
const { data, error, execute } = useAsyncData('latest-messages', () => loadData<Message[]>('/api/messages', { box: 'inbox' }), { server: false, immediate: false });
const latest = computed(() => data.value?.slice(0, 6) ?? []);
const all = computed(() => ({ path: userPath(user.value?.uuid), query: { tab: 'messages' } }));

const menu = ref<HTMLElement>();
const onToggle = (event: Event) => {
  if ((event as ToggleEvent).newState === 'open') void execute();
};
const close = () => menu.value?.hidePopover();
const isWriting = ref(false);
const write = () => {
  close();
  isWriting.value = true;
};
</script>

<template>
  <button type="button" class="app-icon-button relative" popovertarget="messages" :aria-label="unreadMessages ? `Messages, ${unreadMessages} new` : 'Messages'">
    <AppIcon name="mail" />
    <span v-if="unreadMessages" class="absolute right-1 top-1 grid size-[1.125rem] place-items-center rounded-full bg-accent-500 text-xs font-semibold text-secondary-900">{{ unreadMessages > 9 ? '9+' : unreadMessages }}</span>
  </button>
  <div id="messages" ref="menu" popover class="app-popover w-[min(24rem,calc(100vw-2rem))]" @toggle="onToggle">
    <h2 class="px-3 pb-1 pt-2 font-semibold">Messages</h2>
    <AppLoad :data="data" :error="error" what="your messages" class="px-3" @retry="execute()">
      <p v-if="!latest.length" class="px-3 pb-3 pt-1 text-sm text-app-muted">No messages yet.</p>
      <ul v-else class="max-h-[min(24rem,60dvh)] divide-y divide-app-line overflow-y-auto">
        <li v-for="item in latest" :key="item.uuid">
          <NuxtLink :to="{ ...all, query: { ...all.query, message: item.uuid } }" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm hover:bg-app-raised focus-visible:-outline-offset-4" @click="close">
            <AppAvatar :person="item.person" class="size-10 bg-app-raised" />
            <span class="min-w-0 flex-1" :class="item.read_at ? '' : 'font-semibold'">
              <span class="block truncate">{{ item.person.name }}</span>
              <span class="block truncate">{{ item.subject }}</span>
              <span class="block text-xs font-normal text-app-muted">{{ timeAgo(item.created_at) }}</span>
            </span>
            <span v-if="!item.read_at" class="rounded-full bg-accent-500 px-2.5 py-0.5 text-xs font-semibold text-secondary-900">New</span>
          </NuxtLink>
        </li>
      </ul>
    </AppLoad>
    <div class="mt-1 flex justify-between gap-2 border-t border-app-line pt-1 text-sm font-medium text-app-link">
      <NuxtLink :to="all" class="flex min-h-11 items-center rounded-lg px-3 hover:bg-app-raised" @click="close">See all</NuxtLink>
      <button type="button" class="flex min-h-11 items-center gap-2 rounded-lg px-3 hover:bg-app-raised" @click="write"><AppIcon name="plus" class="!size-4" />New message</button>
    </div>
  </div>
  <MessagesForm v-if="isWriting" @close="isWriting = false" />
</template>
