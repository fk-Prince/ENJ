<script setup lang="ts">
import type { Activity } from '~/api/types';

/** Beside an open section, for students: how far their own work is, and the file they saved to submit later. */
const props = defineProps<{ item: Activity; /** In a closed term or an older class. */ readOnly: boolean }>();
const emit = defineEmits<{ changed: [text?: string] }>();

const own = computed(() => props.item.submission);
const percent = computed(() => percentOf(own.value?.score ?? 0, props.item.max_score ?? 0));
const label = computed(() => (own.value && takesFile(props.item) ? submissionLabel(own.value.number, props.item.max_submissions) : ''));
const status = computed(() => {
  if (props.readOnly) return isQuiz(props.item.type) ? "You didn't answer this quiz." : "You didn't submit anything.";
  if (isClosed(props.item)) return 'The due date is over, and late work is not accepted.';
  if (isQuiz(props.item.type)) return 'Answer the questions on this page. You see your score right after you submit them.';
  return props.item.draft ? '' : 'Nothing submitted yet.';
});

const canSend = computed(() => !props.readOnly && canSubmit(props.item));
const draftNote = computed(() => {
  if (canSend.value) return "You can't submit anything else until you submit or remove it.";
  if (props.readOnly) return '';
  if (isClosed(props.item)) return own.value ? 'The due date is over, and late work is not accepted.' : '';
  return "Your teacher doesn't allow another submission anymore.";
});
const { saving, message, submit } = useForm();

const asking = ref<'submit' | 'remove'>();
const remove = async () => {
  await apiRequest(`/api/activities/${props.item.uuid}/draft`, 'DELETE');
  emit('changed', 'Removed your saved file.');
};
const title = ref<HTMLElement>();
// The buttons are gone after it.
const close = async () => {
  asking.value = undefined;
  await nextTick();
  title.value?.focus();
};
</script>

<template>
  <section aria-labelledby="own-work" class="app-card text-sm">
    <h2 id="own-work" ref="title" tabindex="-1" class="text-base font-semibold focus-visible:outline-none">Your work</h2>
    <div v-if="own?.graded_at" class="mt-3 grid justify-items-center"><AppRing :percent="percent" :label="`${percent}% of the highest score`" /></div>
    <template v-if="own">
      <p class="mt-3 flex items-center gap-2 font-medium"><AppIcon name="check" class="!size-4 text-app-link" />Submitted</p>
      <p v-if="label" class="mt-1 text-app-muted">{{ label }}</p>
      <p v-if="own.graded_at" class="mt-2 font-semibold">Score: {{ own.score }} of {{ item.max_score }}</p>
      <p v-else class="mt-1 text-app-muted">Not graded yet</p>
      <p v-if="own.feedback" class="mt-1 whitespace-pre-line break-words text-app-muted">{{ own.feedback }}</p>
    </template>
    <p v-else-if="status" class="mt-3 text-app-muted">{{ status }}</p>

    <div v-if="item.draft" class="mt-3" :class="own || status ? 'border-t border-app-line pt-3' : ''">
      <p class="font-medium">Saved, not submitted yet</p>
      <button type="button" class="min-h-11 max-w-full break-words text-left text-app-link underline underline-offset-4 disabled:opacity-60" :disabled="saving" @click="submit(() => downloadFile(item.draft!.file))">{{ item.draft.file.name }}</button>
      <p v-if="draftNote" class="text-app-muted">{{ draftNote }}</p>
      <AppAlert :message="message" class="mt-3" />
      <div v-if="!readOnly" class="mt-3 flex flex-wrap gap-2">
        <button v-if="canSend" type="button" class="pill-primary !px-5 !text-sm" aria-label="Submit saved work" @click="asking = 'submit'">Submit</button>
        <button type="button" class="app-button" aria-label="Remove saved work" @click="asking = 'remove'">Remove</button>
      </div>
    </div>

    <CourseSubmitSaved v-if="asking === 'submit'" :item="item" @changed="emit('changed', $event)" @close="close" />
    <AppConfirm v-else-if="asking === 'remove'" title="Remove saved work?" button="Remove" :action="remove" @close="close"><span class="break-words">"{{ item.draft?.file.name }}" will be gone. You can't undo this.</span></AppConfirm>
  </section>
</template>
