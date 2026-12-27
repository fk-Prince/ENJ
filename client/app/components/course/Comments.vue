<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { Activity, ActivityComment } from '~/api/types';

/** What a student and their teacher write to each other about a section. Teachers and admins say which student. */
const props = defineProps<{ activity: Activity; inClass?: string; student?: { uuid: string; name: string }; /** In a closed term or an older class. */ readOnly?: boolean }>();

const api = `/api/activities/${props.activity.uuid}/comments`;
const url = `${api}?${new URLSearchParams({ ...(props.inClass ? { class: props.inClass } : {}), ...(props.student ? { student: props.student.uuid } : {}) })}`;
const { data, error, refresh } = useAsyncData(url, () => loadData<ActivityComment[]>(url), { server: false, lazy: true });

const text = ref('');
const files = ref<File[]>([]);
const isRecording = ref(false);
const { saving, message, errors, submit } = useForm();
watch([text, files, isRecording], () => {
  message.value = '';
  errors.value = {};
});
const canPost = computed(() => !saving.value && (!!text.value.trim() || files.value.length > 0));
const post = async () => {
  if (!canPost.value) return;
  const done = await submit(async () => {
    if (isRecording.value) throw new ApiError('Stop the recording first.');
    const added = await apiRequest<{ data: ActivityComment }>(api, 'POST', {
      body: text.value,
      ...(files.value.length ? { files: files.value } : {}),
      ...(props.student ? { student_uuid: props.student.uuid } : {}),
      ...(props.inClass ? { class: props.inClass } : {}),
    });
    data.value = [...(data.value ?? []), added.data];
  });
  if (!done) return;
  text.value = '';
  files.value = [];
};

// The other side may have answered in the meantime. When this fails, the comments that are there stay.
const reload = async () => {
  if (data.value && !saving.value) data.value = await loadData<ActivityComment[]>(url).catch(() => data.value);
};
onMounted(() => window.addEventListener('focus', reload));
onBeforeUnmount(() => window.removeEventListener('focus', reload));

const changed = (comment: ActivityComment) => {
  data.value = data.value?.map((item) => (item.uuid === comment.uuid ? comment : item));
};
const removing = ref<ActivityComment>();
const remove = async () => {
  const { uuid } = removing.value!;
  await apiRequest(`/api/comments/${uuid}`, 'DELETE');
  data.value = data.value?.filter((item) => item.uuid !== uuid);
};
</script>

<template>
  <div>
    <AppLoad :data="data" :error="error" what="the comments" @retry="refresh()">
      <ul v-if="data?.length" class="divide-y divide-app-line">
        <CourseComment v-for="item in data" :key="item.uuid" :item="item" @changed="changed" @remove="removing = item" />
      </ul>
      <p v-else-if="readOnly" class="text-sm text-app-muted">There are no comments.</p>
      <p v-else class="text-sm text-app-muted">No comments yet. {{ student ? `${student.name} gets a notification when you write one.` : 'Ask your teacher something about this.' }}</p>

      <p v-if="readOnly" class="mt-3 text-sm text-app-muted">This class is over, so you can't write comments anymore.</p>
      <form v-else class="mt-4" novalidate @submit.prevent="post">
        <AppInput v-model="text" label="Write a comment" :rows="3" :maxlength="5000" :error="errors.body" @keydown.ctrl.enter.prevent="post" @keydown.meta.enter.prevent="post" />
        <MessagesAttachments v-model="files" v-model:recording="isRecording" documents :error="errors.body ? '' : message" class="mt-2">
          <button type="submit" class="pill-primary ml-auto !px-5 !text-sm disabled:cursor-not-allowed disabled:opacity-60" :disabled="!canPost" title="Ctrl+Enter">{{ saving ? 'Posting…' : 'Post' }}</button>
        </MessagesAttachments>
      </form>
    </AppLoad>

    <AppConfirm v-if="removing" title="Remove comment?" button="Remove" :action="remove" @close="removing = undefined">Your comment{{ removing.files.length ? ` and its ${fileCount(removing.files.length)}` : '' }} will be gone. You can't undo this.</AppConfirm>
  </div>
</template>
