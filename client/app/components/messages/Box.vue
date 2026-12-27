<script setup lang="ts">
import type { Message } from '~/api/types';

type BoxId = 'inbox' | 'sent';
interface Page { data: Message[]; meta: { current_page: number; last_page: number } }

const { refresh: refreshCounts, unreadMessages } = useInbox();
const box = ref<BoxId>('inbox');
const tabs = computed<{ id: BoxId; label: string; count?: number }[]>(() => [
  { id: 'inbox', label: 'Received', count: unreadMessages.value || undefined },
  { id: 'sent', label: 'Sent' },
]);

const search = ref('');
const query = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, (text) => {
  clearTimeout(timer);
  timer = setTimeout(() => (query.value = text.trim()), 300);
});
onBeforeUnmount(() => clearTimeout(timer));

const load = (page = 1) => apiRequest<Page>('/api/messages', 'GET', { box: box.value, search: query.value, page });
const { data, error, refresh } = useAsyncData('messages', () => load(), { server: false, lazy: true, watch: [box, query] });
const messages = computed(() => data.value?.data ?? []);
const { selected, chosen, allChosen, toggleAll, clear } = useSelection(() => messages.value);
watch([box, query], clear);

const { saving, message: problem, submit } = useForm();
const loadMore = () => submit(async () => {
  const next = await load(data.value!.meta.current_page + 1);
  data.value = { ...next, data: [...messages.value, ...next.data] };
});
const reload = () => Promise.all([refresh(), refreshCounts()]);
const mark = async (uuids: string[], read: boolean) => {
  if (await submit(() => apiRequest('/api/messages/read', 'POST', { uuids, read }))) clear();
  await reload();
};

const open = ref<Message>();
const read = (uuid: string, isNew: boolean) => submit(async () => {
  open.value = (await apiRequest<{ data: Message }>(`/api/messages/${uuid}`)).data;
  if (isNew) await reload();
});
// From the envelope in the top bar.
const route = useRoute();
watch(() => route.query.message, async (uuid) => {
  if (!uuid) return;
  await navigateTo({ query: { tab: 'messages' } }, { replace: true });
  await read(String(uuid), true);
}, { immediate: import.meta.client });
const markOpenUnread = async () => {
  const { uuid } = open.value!;
  open.value = undefined;
  await mark([uuid], false);
};

const isWriting = ref(false);
const reply = ref<Message>();
const answer = () => {
  reply.value = open.value;
  open.value = undefined;
};

const removing = ref<string[]>();
const remove = async () => {
  await apiRequest('/api/messages', 'DELETE', { uuids: removing.value });
  open.value = undefined;
  clear();
  await reload();
};
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center gap-3">
      <AppPillTabs v-model="box" :tabs="tabs" label="Messages" panel="message-list" />
      <AppSearch v-model="search" label="Search messages" placeholder="Search messages" class="w-full max-sm:order-last sm:w-64" />
      <button type="button" class="pill-primary ml-auto gap-2 !px-5" @click="isWriting = true"><AppIcon name="plus" class="!size-4" />New message</button>
    </div>
    <AppAlert :message="problem" class="mt-4" />

    <div id="message-list" role="tabpanel" :aria-labelledby="`tab-${box}`" class="mt-4">
      <AppLoad :data="data" :error="error" what="your messages" @retry="refresh()">
        <div v-if="messages.length" class="overflow-hidden rounded-xl bg-app-card">
          <div class="flex min-h-[4.25rem] flex-wrap items-center gap-3 border-b border-app-line px-4 py-3 sm:px-6">
            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm"><input type="checkbox" class="app-check" :checked="allChosen" :indeterminate="chosen.length > 0 && !allChosen" @change="toggleAll" />{{ chosen.length ? `${chosen.length} selected` : 'Select all' }}</label>
            <div v-if="chosen.length" class="flex flex-wrap gap-2 sm:ml-auto">
              <template v-if="box === 'inbox'">
                <button type="button" class="app-button" :disabled="saving" @click="mark(chosen, true)">Mark as read</button>
                <button type="button" class="app-button" :disabled="saving" @click="mark(chosen, false)">Mark as unread</button>
              </template>
              <button type="button" class="app-button" @click="removing = chosen">Remove</button>
            </div>
          </div>
          <ul class="divide-y divide-app-line">
            <li v-for="item in messages" :key="item.uuid" class="flex items-center pl-1 transition-colors hover:bg-app-raised sm:pl-3">
              <label class="grid size-11 shrink-0 cursor-pointer place-items-center"><input v-model="selected" type="checkbox" :value="item.uuid" class="app-check" :aria-label="`Select ${item.subject}`" /></label>
              <button type="button" class="flex min-w-0 flex-1 items-center gap-3 py-3 pr-4 text-left focus-visible:-outline-offset-4 sm:pr-6" @click="read(item.uuid, !item.is_mine && !item.read_at)">
                <AppAvatar :person="item.person" class="size-10 bg-app-raised text-sm" />
                <span class="min-w-0 flex-1" :class="!item.is_mine && !item.read_at ? 'font-semibold' : ''">
                  <span class="flex items-baseline justify-between gap-3"><span class="truncate">{{ item.is_mine ? `To ${item.person.name}` : item.person.name }}</span><span class="shrink-0 text-xs font-normal text-app-muted">{{ timeAgo(item.created_at) }}</span></span>
                  <span class="mt-0.5 block truncate text-sm">{{ item.subject }}<span class="ml-2 font-normal text-app-muted">{{ item.body }}</span></span>
                </span>
                <AppIcon v-if="item.files.length" name="paperclip" class="!size-4 text-app-muted" /><span v-if="item.files.length" class="sr-only">with files</span>
                <span v-if="!item.is_mine && !item.read_at" class="rounded-full bg-accent-500 px-2.5 py-0.5 text-xs font-semibold text-secondary-900">New</span>
              </button>
            </li>
          </ul>
        </div>
        <p v-else class="py-4 text-app-muted">{{ query ? 'No messages match. Try a name or a word from the subject.' : box === 'inbox' ? 'No messages yet.' : "You haven't sent any messages yet." }}</p>
        <button v-if="data && data.meta.current_page < data.meta.last_page" type="button" class="app-button mt-4" :disabled="saving" @click="loadMore">Show older messages</button>
      </AppLoad>
    </div>

    <AppDialog v-if="open" :title="open.subject" wide @close="open = undefined">
      <div class="flex items-center gap-3">
        <AppAvatar :person="open.person" class="size-11 bg-app-raised" />
        <p class="min-w-0 text-sm"><NuxtLink :to="userPath(open.person.uuid)" class="block text-base font-medium underline-offset-4 hover:underline">{{ open.is_mine ? `To ${open.person.name}` : open.person.name }}</NuxtLink><span class="text-app-muted">{{ longDate(open.created_at) }}, {{ schoolTime(open.created_at) }}</span></p>
      </div>
      <p v-if="open.body" class="mt-5 max-w-prose whitespace-pre-line break-words leading-relaxed">{{ open.body }}</p>
      <MessagesFiles v-if="open.files.length" :files="open.files" class="mt-5" />
      <template #buttons>
        <button type="button" class="app-icon-button mr-auto" aria-label="Remove message" @click="removing = [open.uuid]"><AppIcon name="trash" /></button>
        <button v-if="!open.is_mine" type="button" class="app-button" @click="markOpenUnread">Mark as unread</button>
        <button type="button" class="pill-primary" @click="answer">{{ open.is_mine ? 'Write again' : 'Reply' }}</button>
      </template>
    </AppDialog>
    <MessagesForm v-if="isWriting || reply" :reply="reply" @close="isWriting = false; reply = undefined" @sent="reload" />
    <AppConfirm v-if="removing" :title="removing.length === 1 ? 'Remove message?' : `Remove ${removing.length} messages?`" button="Remove" :action="remove" @close="removing = undefined">This removes your copy for good. The other person keeps theirs.</AppConfirm>
  </div>
</template>
