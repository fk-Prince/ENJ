<script setup lang="ts">
import type { ActivityComment } from '~/api/types';

/** One comment. People change the text of their own right here. */
const props = defineProps<{ item: ActivityComment }>();
const emit = defineEmits<{ changed: [comment: ActivityComment]; remove: [] }>();

const root = ref<HTMLElement>();
const text = ref('');
const isEditing = ref(false);
const { saving, message, errors, submit } = useForm();
const canSave = computed(() => !saving.value && (!!text.value.trim() || props.item.files.length > 0));

const edit = async () => {
  text.value = props.item.body ?? '';
  message.value = '';
  isEditing.value = true;
  await nextTick();
  root.value?.querySelector('textarea')?.focus();
};
const close = async () => {
  isEditing.value = false;
  await nextTick();
  root.value?.querySelector<HTMLElement>('[data-edit]')?.focus();
};
const save = async () => {
  if (!canSave.value) return;
  const done = await submit(async () => emit('changed', (await apiRequest<{ data: ActivityComment }>(`/api/comments/${props.item.uuid}`, 'PUT', { body: text.value })).data));
  if (done) await close();
};
</script>

<template>
  <li ref="root" class="py-4 first:pt-0">
    <div class="flex items-start gap-3">
      <AppAvatar :person="item.author" class="size-10 bg-app-raised text-sm" />
      <div class="min-w-0 flex-1">
        <p class="break-words text-sm font-semibold">{{ item.author.name }}</p>
        <p class="text-xs text-app-muted"><time :datetime="item.created_at">{{ timeAgo(item.created_at) }}</time><template v-if="item.is_edited">, edited</template></p>
      </div>
      <div v-if="item.can_change && !isEditing" class="-mr-2 -mt-1 flex shrink-0">
        <button type="button" data-edit class="app-icon-button !w-9" aria-label="Edit your comment" title="Edit" @click="edit"><AppIcon name="edit" class="!size-4" /></button>
        <button type="button" class="app-icon-button !w-9" aria-label="Remove your comment" title="Remove" @click="$emit('remove')"><AppIcon name="trash" class="!size-4" /></button>
      </div>
    </div>
    <form v-if="isEditing" class="mt-3" novalidate @submit.prevent="save">
      <AppInput v-model="text" label="Your comment" :rows="3" :maxlength="5000" :error="errors.body" @keydown.ctrl.enter.prevent="save" @keydown.meta.enter.prevent="save" @keydown.esc.stop="close" />
      <p v-if="message && !errors.body" role="alert" class="mt-2 text-xs text-app-danger">{{ message }}</p>
      <div class="mt-2 flex justify-end gap-2">
        <button type="button" class="app-button" @click="close">Cancel</button>
        <button type="submit" class="pill-primary !px-5 !text-sm disabled:cursor-not-allowed disabled:opacity-60" :disabled="!canSave">{{ saving ? 'Saving…' : 'Save' }}</button>
      </div>
    </form>
    <AppText v-else-if="item.body" :text="item.body" class="mt-2 text-sm" />
    <MessagesFiles v-if="item.files.length" :files="item.files" class="mt-3" />
  </li>
</template>
