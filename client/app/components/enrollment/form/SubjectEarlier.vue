<script setup lang="ts">
/** What a student took here before, and how it ended. Each answer is saved right away: prerequisites and the suggestion depend on it. */
const props = defineProps<{ url: string; earlier: EarlierSubject[] }>();
const emit = defineEmits<{ changed: [] }>();

type Result = EarlierSubject['result'];
const RESULTS: { value: Result; label: string }[] = [{ value: 'passed', label: 'Passed' }, { value: 'failed', label: 'Failed' }, { value: null, label: 'Not recorded' }];
const id = useId();
const keyOf = ({ course, term }: EarlierSubject) => `${course.uuid} ${term.uuid}`;

/** What was clicked here, until the list is loaded again. */
const wanted = ref<Record<string, Result>>({});
const problems = ref<Record<string, string>>({});
const shown = (item: EarlierSubject) => {
  const key = keyOf(item);
  return key in wanted.value ? wanted.value[key]! : item.result;
};
const missing = computed(() => props.earlier.filter((item) => !shown(item)).length);
// Only at the start, so it doesn't close under someone's hands.
const startsOpen = missing.value > 0;

const running = new Map<string, Promise<boolean>>();
/** One request at a time for each subject, so the last click always wins. */
const send = async (item: EarlierSubject, before: Result) => {
  const key = keyOf(item);
  let saved = before;
  let isFine = true;
  try {
    while (wanted.value[key] !== saved) {
      const result = wanted.value[key]!;
      await apiRequest(`${props.url}/results`, 'PUT', { course_uuid: item.course.uuid, term_uuid: item.term.uuid, result });
      saved = result;
    }
  } catch (error) {
    wanted.value[key] = saved;
    problems.value[key] = `This isn't saved. ${errorText(error)}`;
    isFine = false;
  }
  running.delete(key);
  if (saved !== before) emit('changed');
  return isFine;
};
const choose = (item: EarlierSubject, result: Result) => {
  const key = keyOf(item);
  const before = shown(item);
  if (result === before) return;
  wanted.value[key] = result;
  delete problems.value[key];
  if (!running.has(key)) running.set(key, send(item, before));
};
watch(() => props.earlier, () => {
  wanted.value = Object.fromEntries(Object.entries(wanted.value).filter(([key]) => running.has(key)));
});

/** Waits for what is being saved, and answers whether that worked. */
const finish = async () => (await Promise.all(running.values())).every(Boolean);
defineExpose({ finish });
</script>

<template>
  <details :open="startsOpen" class="group border-y border-app-line">
    <summary class="flex min-h-14 cursor-pointer list-none items-center gap-3 [&::-webkit-details-marker]:hidden">
      <h3 class="font-semibold">Earlier subjects</h3>
      <span v-if="missing" class="text-sm text-app-muted">{{ missing }} not recorded</span>
      <AppIcon name="down" class="ml-auto !size-4 text-app-muted transition-transform duration-200 group-open:rotate-180" />
    </summary>
    <ul class="max-h-[28rem] divide-y divide-app-line overflow-y-auto border-t border-app-line">
      <li v-for="(item, index) in earlier" :key="keyOf(item)" class="flex flex-wrap items-center gap-x-6 gap-y-2 py-3">
        <p class="min-w-0 flex-1 basis-60 break-words text-sm"><span class="font-medium">{{ item.course.title }}</span><span class="block text-app-muted">{{ item.course.code }}, {{ item.term.name }}</span></p>
        <fieldset class="min-w-0" :aria-describedby="problems[keyOf(item)] ? `${id}-${index}` : undefined">
          <legend class="sr-only">Result of {{ item.course.title }}, {{ item.term.name }}</legend>
          <div class="flex flex-wrap gap-2">
            <label
              v-for="result in RESULTS"
              :key="result.label"
              class="relative flex min-h-11 cursor-pointer items-center rounded-lg border-[1.5px] px-3.5 text-sm transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/50"
              :class="shown(item) === result.value ? 'border-primary-500 bg-primary-500/10 font-semibold' : 'border-app-line bg-app-bg hover:bg-app-raised'"
            >
              <input type="radio" class="sr-only" :name="`${id}-result-${index}`" :checked="shown(item) === result.value" @change="choose(item, result.value)" />{{ result.label }}
            </label>
          </div>
        </fieldset>
        <p v-if="problems[keyOf(item)]" :id="`${id}-${index}`" role="alert" class="basis-full text-xs text-app-danger">{{ problems[keyOf(item)] }}</p>
      </li>
    </ul>
  </details>
</template>
