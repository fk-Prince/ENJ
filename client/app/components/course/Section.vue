<script setup lang="ts">
import type { Activity, CourseDetails } from '~/api/types';

/** One handout, text or activity, with the buttons to go to the one before and after it. */
const props = defineProps<{ item: Activity; course: CourseDetails; canManage: boolean }>();
const emit = defineEmits<{ changed: [text?: string]; edit: [item: Activity]; remove: [item: Activity] }>();

const user = useUser();
const isStudent = computed(() => user.value?.role === 'student');
const groups = computed(() => moduleGroups(props.course));
const all = computed(() => groups.value.flatMap((group) => group.items));
const index = computed(() => all.value.findIndex((item) => item.uuid === props.item.uuid));
const previous = computed(() => all.value[index.value - 1]);
const next = computed(() => all.value[index.value + 1]);
/** Only a class submits files or answers a quiz. */
const hasFiles = computed(() => props.canManage && !!props.course.class && hasScore(props.item));
const group = computed(() => groups.value.find((one) => one.items.some((item) => item.uuid === props.item.uuid)));

type Part = 'instructions' | 'submissions';
const PARTS: { id: Part; label: string }[] = [{ id: 'instructions', label: isQuiz(props.item.type) ? 'Questions' : 'Instructions' }, { id: 'submissions', label: 'Student work' }];
const part = ref<Part>('instructions');

/** What a student can do with their own work. The main one gets the color. */
const workButtons = computed(() => {
  if (!isStudent.value || !takesFile(props.item)) return [];
  const { submission, draft } = props.item;
  return [
    ...(submission ? [{ id: 'view' as const, label: 'View submission', isMain: !draft || !canWork.value }] : []),
    ...(!canWork.value ? [] : draft ? [{ id: 'saved' as const, label: 'Submit saved work', isMain: true }] : [{ id: 'submit' as const, label: submission ? 'Submit another work' : 'Submit work', isMain: !submission }]),
  ];
});
const working = ref<'view' | 'saved' | 'submit'>();
const work = ref<HTMLElement>();
const focusMain = async () => {
  await nextTick();
  work.value?.querySelector<HTMLElement>('[data-main]')?.focus();
};
const closeSaved = () => {
  working.value = undefined;
  void focusMain();
};
// The button they used becomes another one once the page has loaded it.
let isWaiting = false;
const changeWork = (text?: string) => {
  isWaiting = !!text;
  emit('changed', text);
};
watch(() => [props.item.submission?.number, props.item.draft?.saved_at], () => {
  if (isWaiting) void focusMain();
  isWaiting = false;
});

const { saving, message, submit } = useForm();
/** Texts and handouts count as done once the student goes on. */
const canFinish = computed(() => isStudent.value && !onlyLooking(props.course.class));
const canWork = computed(() => canFinish.value && canSubmit(props.item));
const mustFinish = computed(() => canFinish.value && !hasScore(props.item) && !props.item.is_finished);
const setFinished = (finished: boolean) => submit(() => apiRequest(`/api/activities/${props.item.uuid}/finish`, finished ? 'POST' : 'DELETE'));
const goOn = async () => {
  if (mustFinish.value) {
    if (!(await setFinished(true))) return;
    emit('changed');
  }
  await navigateTo(courseLink(props.course, next.value?.uuid));
};
const undo = async () => {
  if (await setFinished(false)) emit('changed');
};
</script>

<template>
  <section aria-labelledby="section-title">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <NuxtLink v-if="previous" :to="courseLink(course, previous.uuid)" class="app-button gap-2"><AppIcon name="left" class="!size-3.5" />Previous</NuxtLink>
      <NuxtLink v-else :to="courseLink(course)" class="app-button gap-2"><AppIcon name="left" class="!size-3.5" />Modules</NuxtLink>
      <p class="order-last w-full text-balance text-center font-semibold md:order-none md:w-auto md:flex-1 md:text-lg">{{ group?.title }}</p>
      <button type="button" class="pill-primary gap-2 !px-5 !text-sm disabled:opacity-60" :disabled="saving" @click="goOn">{{ mustFinish ? (next ? 'Finish and continue' : 'Finish') : next ? 'Continue' : 'Back to modules' }}<AppIcon v-if="next" name="right" class="!size-3.5" /></button>
    </div>

    <div class="mt-5 flex flex-wrap items-center gap-x-3 gap-y-2">
      <h2 id="section-title" class="mr-auto min-w-0 text-balance break-words text-xl font-semibold">{{ sectionTitle(course, item) }}<span v-if="course.class && !item.given_at" class="ml-3 whitespace-nowrap rounded-full bg-app-raised px-2.5 py-1 align-middle text-xs font-medium text-app-muted">Not given yet</span></h2>
      <template v-if="canManage && item.can_edit">
        <button type="button" class="app-button" :aria-label="`Edit ${item.title}`" @click="$emit('edit', item)">Edit</button>
        <button type="button" class="app-button" :aria-label="`Remove ${item.title}`" @click="$emit('remove', item)">Remove</button>
      </template>
      <button v-else-if="canManage && course.class" type="button" class="app-button" @click="$emit('edit', item)">{{ !item.given_at ? 'Give to class' : hasScore(item) ? 'Change due date' : 'Change for class' }}</button>
      <div v-if="workButtons.length" ref="work" class="flex flex-wrap gap-2">
        <button v-for="button in workButtons" :key="button.id" type="button" :class="button.isMain ? 'pill-primary !px-5 !text-sm' : 'app-button'" :data-main="button.isMain || undefined" @click="working = button.id">{{ button.label }}</button>
      </div>
    </div>
    <AppPillTabs v-if="hasFiles" v-model="part" :tabs="PARTS" label="Parts of this section" panel="section-part" class="mt-4" />
    <AppAlert :message="message" class="mt-4" />

    <div id="section-part" class="mt-4 space-y-4" :role="hasFiles ? 'tabpanel' : undefined" :aria-labelledby="hasFiles ? `tab-${part}` : undefined">
      <div v-if="part === 'submissions' && hasFiles" class="app-card"><CourseSubmissions :key="course.class?.uuid" :activity="item" :in-class="course.class?.uuid" /></div>
      <template v-else-if="item.quiz">
        <div v-if="item.instructions" class="app-card space-y-4">
          <h3 class="font-semibold">Instructions</h3>
          <AppText :text="item.instructions" class="max-w-[75ch]" />
        </div>
        <CourseQuiz :item="item" :quiz="item.quiz" :can-work="canFinish" @submitted="$emit('changed')" @changed="$emit('changed')" />
      </template>
      <div v-else class="app-card space-y-4">
          <h3 v-if="hasScore(item)" class="font-semibold">Instructions</h3>
          <AppText v-if="item.instructions" :text="item.instructions" class="max-w-[75ch]" />
          <CourseFile v-if="item.file" :key="item.file.uuid" :file="item.file" />
          <p v-if="!item.file && !item.instructions" class="text-app-muted">{{ canManage && item.can_edit ? 'No instructions yet. Use Edit to add a text or a PDF.' : canManage ? 'No instructions yet.' : 'Your teacher gave no written instructions.' }}</p>
          <p v-if="isStudent && item.is_finished" class="flex flex-wrap items-center gap-x-4 border-t border-app-line pt-3 text-sm"><span class="flex items-center gap-2 text-app-link"><AppIcon name="check" class="!size-4" />Finished</span><button v-if="canFinish" type="button" class="min-h-11 text-app-muted underline underline-offset-4" :disabled="saving" @click="undo">Mark as not finished</button></p>
      </div>
    </div>

    <CourseSubmitWork v-if="working === 'submit'" :item="item" @changed="changeWork" @close="working = undefined" />
    <CourseSubmitSaved v-else-if="working === 'saved'" :item="item" @changed="changeWork" @close="closeSaved" />
    <CourseViewSubmission v-else-if="working === 'view' && item.submission" :item="item" :submission="item.submission" @close="working = undefined" />
  </section>
</template>
