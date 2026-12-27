<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { Message, Person } from '~/api/types';

/** A new message, to someone you choose or to the person in `to`. With `reply` it answers that message. */
const props = defineProps<{ to?: Pick<Person, 'uuid' | 'name' | 'detail'>; reply?: Message }>();
const emit = defineEmits<{ close: []; sent: [] }>();

const to = props.reply?.person ?? props.to;
const subject = props.reply?.subject ?? '';
const form = reactive({ recipient_uuid: to?.uuid ?? '', subject: subject && !/^re:/i.test(subject) ? `Re: ${subject}`.slice(0, 150) : subject, body: '' });
const files = ref<File[]>([]);
const isRecording = ref(false);
const { saving, message, errors, submit } = useForm();
// Recording or adding something answers what went wrong before.
watch([files, isRecording], () => {
  message.value = '';
  errors.value = {};
});
const fileError = computed(() => errors.value[Object.keys(errors.value).find((field) => field.startsWith('files')) ?? '']);
const { items, find } = usePeopleSearch<Person>(
  async (search) => (to ? [to as Person] : (await apiRequest<{ data: Person[] }>('/api/messages/contacts', 'GET', { search })).data),
  () => form.recipient_uuid,
);

const send = async () => {
  const done = await submit(() => {
    if (isRecording.value) throw new ApiError('Stop the recording first.');
    return apiRequest('/api/messages', 'POST', { ...form, recipient_uuid: form.recipient_uuid || null, ...(files.value.length ? { files: files.value } : {}) });
  });
  if (!done) return;
  useToast().success('Sent your message.');
  emit('sent');
  emit('close');
};
</script>

<template>
  <AppForm :title="to ? `Message to ${to.name}` : 'New message'" button="Send" :saving="saving" :message="message" @close="$emit('close')" @save="send">
    <AppCombobox v-if="!to" v-model="form.recipient_uuid" label="To" required search remote :items="items" placeholder="Choose a person" :error="errors.recipient_uuid" class="sm:col-span-full" @find="find" />
    <AppInput v-model="form.subject" label="Subject" required :maxlength="150" autocomplete="off" :error="errors.subject" class="sm:col-span-full" />
    <AppInput v-model="form.body" label="Message" :rows="7" :maxlength="5000" :error="errors.body" class="sm:col-span-full" />
    <MessagesAttachments v-model="files" v-model:recording="isRecording" :error="fileError" class="sm:col-span-full" />
  </AppForm>
</template>
