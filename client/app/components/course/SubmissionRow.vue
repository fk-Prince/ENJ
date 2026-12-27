<script setup lang="ts">
import type { Activity, EarlierSubmission } from '~/api/types';

/** One submission of a student in a list: when, the file and how it was graded. */
const props = defineProps<{ item: Omit<EarlierSubmission, 'file'> & { file: EarlierSubmission['file'] | null }; activity: Activity; /** The newest one, which counts. */ isNewest?: boolean }>();
const { saving, message, submit } = useForm();
const label = computed(() => submissionLabel(props.item.number, props.activity.max_submissions));
const time = computed(() => dateTimeText(props.item.submitted_at));
</script>

<template>
  <li class="py-4 text-sm">
    <p class="flex flex-wrap items-center gap-x-3 gap-y-1"><span class="font-semibold">{{ label || time }}</span><span v-if="isNewest && item.number > 1" class="rounded-full bg-app-raised px-2.5 py-1 text-xs font-medium">This one counts</span></p>
    <p v-if="label || isLate(activity, item.submitted_at)" class="mt-0.5 text-app-muted">{{ [...(label ? [time] : []), ...(isLate(activity, item.submitted_at) ? ['Late'] : [])].join(', ') }}</p>
    <button v-if="item.file" type="button" class="min-h-11 max-w-full break-words text-left text-app-link underline underline-offset-4 disabled:opacity-60" :disabled="saving" @click="submit(() => downloadFile(item.file!))">{{ item.file.name }}</button>
    <p v-if="item.graded_at" class="font-medium">Score: {{ item.score }} of {{ activity.max_score }}</p>
    <p v-else class="text-app-muted">{{ isNewest ? 'Not graded yet' : 'Not graded' }}</p>
    <p v-if="item.feedback" class="mt-1 whitespace-pre-line break-words text-app-muted">{{ item.feedback }}</p>
    <AppAlert :message="message" class="mt-3" />
  </li>
</template>
