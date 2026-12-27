<script setup lang="ts">
import type { Activity, Submission } from '~/api/types';

/** For the teacher and admins: the newest work of one student with its grade, and what they submitted before it. */
const props = defineProps<{ submission: Submission; activity: Activity }>();

const max = computed(() => props.activity.max_score ?? 0);
const label = computed(() => (takesFile(props.activity) ? submissionLabel(props.submission.number, props.activity.max_submissions) : ''));
const graded = ref(props.submission.graded_at !== null);
const form = reactive({ score: props.submission.score ?? '', feedback: props.submission.feedback ?? '' });
const { saving, message, errors, submit } = useForm();

const save = async () => {
  // With the number, a grade never lands on work that came in meanwhile.
  if (await submit(() => apiRequest(`/api/submissions/${props.submission.uuid}`, 'PATCH', { ...form, number: props.submission.number }))) graded.value = true;
};
</script>

<template>
  <div class="text-sm">
    <form class="flex flex-wrap items-start gap-x-4 gap-y-3 py-4" novalidate @submit.prevent="save">
      <div class="min-w-0 flex-1 basis-48">
        <p class="break-words font-semibold">{{ submission.student?.name }}</p>
        <button v-if="submission.file" type="button" class="min-h-11 max-w-full break-words text-left text-app-link underline underline-offset-4" @click="submit(() => downloadFile(submission.file!))">{{ submission.file.name }}</button>
        <p class="text-app-muted">{{ dateTimeText(submission.submitted_at) }}<span v-if="isLate(activity, submission.submitted_at)" class="ml-2 whitespace-nowrap rounded-full bg-app-raised px-2.5 py-1 text-xs font-medium">Late</span></p>
        <p v-if="label" class="mt-1 text-app-muted">{{ label }}</p>
      </div>
      <AppInput v-model="form.score" :label="`Score of ${max}`" type="number" min="0" :max="max" step="any" :error="errors.score" class="w-32" @input="graded = false" />
      <AppInput v-model="form.feedback" label="Feedback" :error="errors.feedback" class="min-w-0 flex-1 basis-48" @input="graded = false" />
      <button type="submit" class="app-button sm:mt-[1.625rem]" :disabled="saving || graded">{{ saving ? 'Saving…' : graded ? 'Graded' : 'Save grade' }}</button>
      <p v-if="message && !errors.score && !errors.feedback" role="alert" class="w-full text-app-danger">{{ message }}</p>
    </form>
    <details v-if="submission.earlier.length" class="group pb-4">
      <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-2 font-medium text-app-link [&::-webkit-details-marker]:hidden">{{ counted(submission.earlier.length, 'earlier submission', 'earlier submissions') }}<AppIcon name="down" class="!size-3.5 group-open:rotate-180 motion-safe:transition-transform" /></summary>
      <ul class="divide-y divide-app-line">
        <CourseSubmissionRow v-for="item in submission.earlier" :key="item.number" :item="item" :activity="activity" />
      </ul>
    </details>
  </div>
</template>
