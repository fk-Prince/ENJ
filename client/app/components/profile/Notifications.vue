<script setup lang="ts">
const { data, error, refresh, unread } = useInbox();
const items = computed(() => data.value?.data ?? []);
const { selected, chosen, allChosen, toggleAll, clear } = useSelection(() => items.value);
const { saving, message, submit } = useForm();

const run = async (action: () => Promise<unknown>) => {
  if (await submit(action)) clear();
  await refresh();
};
// Without a choice, both buttons are for all of them.
const markRead = () => run(() => apiRequest('/api/notifications/read', 'POST', chosen.value.length ? { uuids: chosen.value } : {}));
const isClearing = ref(false);
const remove = async () => {
  await apiRequest('/api/notifications', 'DELETE', chosen.value.length ? { uuids: chosen.value } : {});
  clear();
  await refresh();
};
</script>

<template>
  <div>
    <AppAlert :message="message" class="mb-4" />
    <AppLoad :data="data" :error="error" what="notifications" @retry="refresh()">
      <div v-if="items.length" class="rounded-xl bg-app-card">
        <div class="flex flex-wrap items-center gap-3 border-b border-app-line px-4 py-3 sm:px-6">
          <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm"><input type="checkbox" class="app-check" :checked="allChosen" :indeterminate="chosen.length > 0 && !allChosen" @change="toggleAll" />{{ chosen.length ? `${chosen.length} selected` : 'Select all' }}</label>
          <div class="ml-auto flex flex-wrap gap-2">
            <button type="button" class="app-button" :disabled="saving || !unread" @click="markRead">{{ chosen.length ? 'Mark as read' : 'Mark all as read' }}</button>
            <button type="button" class="app-button" @click="isClearing = true">{{ chosen.length ? 'Remove' : 'Remove all' }}</button>
          </div>
        </div>
        <ul class="divide-y divide-app-line">
          <li v-for="item in items" :key="item.uuid">
            <label class="flex cursor-pointer items-center gap-3 px-4 py-3.5 hover:bg-app-raised sm:px-6">
              <input v-model="selected" type="checkbox" :value="item.uuid" class="app-check" />
              <NotificationsLine :item="item" />
            </label>
          </li>
        </ul>
      </div>
      <p v-else class="text-app-muted">Nothing here. We'll tell you when something happens in your courses.</p>
    </AppLoad>
    <AppConfirm v-if="isClearing" title="Remove notifications?" button="Remove" :action="remove" @close="isClearing = false">{{ chosen.length ? `This removes the ${chosen.length} you selected.` : 'This removes all your notifications.' }} You can't undo this.</AppConfirm>
  </div>
</template>
