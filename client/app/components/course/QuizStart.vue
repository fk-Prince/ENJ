<script setup lang="ts">
import type { Activity, Quiz } from '~/api/types';

/** What a student sees of a quiz with a time limit before they start it. */
const props = defineProps<{ item: Activity; quiz: Quiz; action: () => Promise<unknown> }>();
const { saving, message, submit } = useForm();

/** The due date comes before the time limit ends, and late work is not accepted. Only known in the browser, because it depends on the time now. */
const isShorter = ref(false);
onMounted(() => {
  isShorter.value = !props.item.allow_late && !!props.item.due_at && new Date(props.item.due_at).getTime() < Date.now() + (props.item.time_limit ?? 0) * 60_000;
});
</script>

<template>
  <div>
    <dl class="flex flex-wrap gap-x-10 gap-y-3">
      <div><dt class="text-sm text-app-muted">Questions</dt><dd class="mt-0.5 text-lg font-semibold">{{ quiz.questions_count }}</dd></div>
      <div><dt class="text-sm text-app-muted">Time limit</dt><dd class="mt-0.5 text-lg font-semibold">{{ durationText(item.time_limit ?? 0) }}</dd></div>
    </dl>
    <p class="mt-4 max-w-[65ch] text-pretty leading-relaxed">The clock keeps running when you close this page. When the time is over, your answers are submitted.</p>
    <p v-if="isShorter" class="mt-2 max-w-[65ch] text-pretty font-medium leading-relaxed">You have less time than the limit, because this quiz is due at {{ schoolTime(item.due_at!) }}.</p>
    <AppAlert :message="message" class="mt-4" />
    <div class="mt-6 flex justify-end">
      <button type="button" class="pill-primary disabled:opacity-60 max-sm:w-full" :disabled="saving" @click="submit(action)">{{ saving ? 'Starting…' : 'Start quiz' }}</button>
    </div>
  </div>
</template>
