<script setup lang="ts">
import type { Activity } from '~/api/types';

/** Beside an open section: what it is worth, when it is due and how it was scored. */
const props = defineProps<{ item: Activity; /** The class that is shown. */ inClass?: string; /** Students can't submit or write here anymore. */ readOnly: boolean }>();
defineEmits<{ changed: [text?: string] }>();
const user = useUser();
const facts = computed(() => [
  { label: 'Type', value: activityType(props.item.type).label },
  ...(props.item.max_score !== null ? [{ label: 'Highest score', value: String(props.item.max_score) }] : []),
  ...(props.item.time_limit && isQuiz(props.item.type) ? [{ label: 'Time limit', value: durationText(props.item.time_limit) }] : []),
  ...(allowsMoreSubmissions(props.item.type) ? [{ label: 'Submissions allowed', value: String(props.item.max_submissions) }] : []),
  ...(props.item.due_at ? [{ label: 'Due', value: dateTimeText(props.item.due_at) }, { label: 'Late work', value: props.item.allow_late ? 'Accepted' : 'Not accepted' }] : props.inClass && hasScore(props.item) ? [{ label: 'Due', value: 'No due date' }] : []),
  ...(props.item.submission?.submitted_at ? [{ label: 'Submitted', value: dateTimeText(props.item.submission.submitted_at) }] : []),
]);
/** While a student answers a multiple choice quiz. One with a time limit has no questions before they start it. */
const isAnswering = computed(() => user.value?.role === 'student' && !props.readOnly && props.item.type === 'multiple_choice' && !!props.item.quiz?.questions.length && !props.item.quiz.result && !isClosed(props.item));
</script>

<template>
  <div class="grid items-start gap-4 sm:max-xl:grid-cols-2">
    <CourseQuizSteps v-if="isAnswering" :key="item.uuid" :item="item" :quiz="item.quiz!" class="sm:max-xl:col-span-full" />
    <section class="app-card">
      <h2 class="font-semibold">Details</h2>
      <dl class="mt-2 divide-y divide-app-line text-sm">
        <div v-for="fact in facts" :key="fact.label" class="flex justify-between gap-3 py-2"><dt class="shrink-0 text-app-muted">{{ fact.label }}</dt><dd class="text-right font-medium">{{ fact.value }}</dd></div>
      </dl>
    </section>
    <CourseOwnWork v-if="user?.role === 'student' && hasScore(item)" :key="item.uuid" :item="item" :read-only="readOnly" @changed="$emit('changed', $event)" />
    <section v-if="user?.role === 'student' && hasScore(item)" class="app-card sm:max-xl:col-span-full">
      <h2 class="mb-3 font-semibold">Comments</h2>
      <CourseComments :key="`${item.uuid} ${inClass}`" :activity="item" :in-class="inClass" :read-only="readOnly" />
    </section>
  </div>
</template>
