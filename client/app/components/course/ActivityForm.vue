<script setup lang="ts">
import type { Activity, ActivityType, CourseDetails } from '~/api/types';

/**
 * Adds or edits a section of a module, and says when the class that is shown gets it. Which fields it has depends on the type.
 * Someone who may not change the section itself only gets the part for the class. Without a class it is about the shared content alone.
 */
const props = defineProps<{ course: CourseDetails; activity: Activity | null; module?: string; type?: ActivityType }>();
const emit = defineEmits<{ close: []; saved: [title: string] }>();

const old = props.activity;
const groupId = useId();
const inClass = props.course.class;
const canEdit = !old || old.can_edit !== false;
const today = useToday();
const weekFromNow = () => `${addDays(today.value, 7)}T23:59`;
/** Students answered it, so only the title, order, instructions and dates can still change. */
const isLocked = !!old?.quiz?.is_answered;
const hasOwnScore = !old?.quiz || isLocked || old.max_score !== old.quiz.questions.length;
const form = reactive({
  type: old?.type ?? props.type ?? ('handout' as ActivityType),
  title: old?.title ?? '',
  lesson_uuid: old?.lesson_uuid ?? props.module ?? (props.course.lessons.length === 1 ? props.course.lessons[0]!.uuid : ''),
  instructions: old?.instructions ?? '',
  // Empty for a quiz means 1 point for each question.
  max_score: (old ? (hasOwnScore ? old.max_score : null) : props.type === 'activity' ? 100 : null) as number | string | null,
  max_submissions: (old && allowsMoreSubmissions(old.type) ? old.max_submissions : 2) as number | string,
  position: old?.position ?? 1,
});
/** The API has the time limit in minutes. Empty for no limit. */
const limit = reactive({
  hours: (old?.time_limit ? Math.floor(old.time_limit / 60) || null : null) as number | string | null,
  minutes: (old?.time_limit ? old.time_limit % 60 || null : null) as number | string | null,
});
const plan = reactive({
  is_given: !old || old.given_at !== null || !canEdit,
  // School time without an offset. The API reads it the same way.
  due_at: old?.due_at ? schoolDateTime(old.due_at) : old ? '' : weekFromNow(),
  allow_late: old?.allow_late ?? true,
});
const quiz = reactive({ rows: quizRows(old?.quiz), extra: (old?.quiz?.extra_answers ?? []).map((text) => ({ text })) });
const hasQuestions = computed(() => isQuiz(form.type));
const file = ref<File>();
const removeFile = ref(false);
const choose = (event: Event) => {
  file.value = (event.target as HTMLInputElement).files?.[0];
};

const mayHaveScore = computed(() => form.type !== 'handout');
const mustHaveScore = computed(() => mayHaveScore.value && form.type !== 'text');
const willHaveScore = computed(() => mustHaveScore.value || (form.type === 'text' && form.max_score !== null && form.max_score !== ''));
watch(() => form.type, () => {
  if (hasQuestions.value) {
    form.max_score = null;
    // A quiz has no file, and the field for it is gone.
    file.value = undefined;
  } else if (mustHaveScore.value && (form.max_score === null || form.max_score === '')) form.max_score = 100;
});
const scoreHint = computed(() => {
  if (hasQuestions.value) return isLocked ? '' : `Leave empty for 1 point per question, now ${quiz.rows.length}.`;
  return mustHaveScore.value ? '' : 'Leave empty if students only have to read it.';
});
// A class that gets it needs a due date.
watch([() => plan.is_given, willHaveScore], ([given, scored]) => {
  if (given && scored && !plan.due_at) plan.due_at = weekFromNow();
}, { immediate: true });
// A quiz stays the kind of quiz it is, and nothing else can become one.
const types = ACTIVITY_TYPES.filter(({ value }) => !old || value === old.type || (!isQuiz(old.type) && !isQuiz(value))).map(({ value, label, detail }) => ({ value, label, detail }));
const modules = computed(() => props.course.lessons.map((item) => ({ value: item.uuid, label: moduleTitle(props.course, item) })));

const { saving, message, errors, submit } = useForm();
const save = async () => {
  const { position, max_score, max_submissions, ...rest } = form;
  const forClass = { ...plan, due_at: willHaveScore.value ? plan.due_at : null };
  const data = {
    ...rest,
    ...(isLocked ? {} : { max_score: willHaveScore.value ? max_score : null }),
    ...(old ? { position } : {}),
    ...(allowsMoreSubmissions(form.type) ? { max_submissions } : {}),
    ...(hasQuestions.value ? { time_limit: Number(limit.hours || 0) * 60 + Number(limit.minutes || 0) || null } : {}),
    ...(!hasQuestions.value ? (file.value ? { file: file.value } : removeFile.value ? { remove_file: true } : {}) : isLocked ? {} : quizData(form.type, quiz.rows, quiz.extra)),
    ...(inClass ? { class_uuid: inClass.uuid, ...forClass } : {}),
  };
  const done = await submit(() => (canEdit
    ? apiRequest(old ? `/api/activities/${old.uuid}` : `/api/courses/${props.course.uuid}/activities`, old ? 'PUT' : 'POST', data)
    : apiRequest(`/api/classes/${inClass!.uuid}/activities/${old!.uuid}`, 'PUT', forClass)));
  if (done) emit('saved', form.title);
};
</script>

<template>
  <AppForm :title="!canEdit ? `Give to class ${inClass?.code}` : old ? `Edit ${activityType(old.type).label.toLowerCase()}` : 'Add section'" :saving="saving" :extra-wide="canEdit && !!inClass" :message="message" @close="$emit('close')" @save="save">
    <div class="grid gap-6 sm:col-span-full" :class="canEdit && inClass ? 'lg:grid-cols-3' : ''">
      <!-- The section itself, the same for every class. -->
      <div v-if="canEdit" class="grid content-start gap-x-5 gap-y-4 sm:grid-cols-2" :class="inClass ? 'lg:col-span-2' : ''">
        <AppCombobox v-model="form.type" label="Type" required :disabled="types.length === 1" :items="types" :error="errors.type" />
        <AppCombobox v-model="form.lesson_uuid" label="Module" required placeholder="Choose a module" :items="modules" :error="errors.lesson_uuid" />
        <AppInput v-model="form.title" label="Title" required :maxlength="150" :error="errors.title" :class="!!old === mayHaveScore ? 'sm:col-span-full' : ''" />
        <AppInput v-if="old" v-model="form.position" label="Order" type="number" min="1" max="1000" :error="errors.position" />
        <AppInput v-if="mayHaveScore" v-model="form.max_score" label="Highest score" :required="mustHaveScore && !hasQuestions" :disabled="isLocked" type="number" min="1" max="999" :hint="scoreHint" :error="errors.max_score" />
        <AppInput v-if="allowsMoreSubmissions(form.type)" v-model="form.max_submissions" label="Submissions allowed" required type="number" min="1" max="10" :error="errors.max_submissions" />
        <div v-if="hasQuestions" role="group" aria-label="Time limit">
          <div class="grid grid-cols-2 gap-3">
            <AppInput v-model="limit.hours" label="Time limit (hours)" type="number" min="0" max="24" :error="errors.time_limit" />
            <AppInput v-model="limit.minutes" label="Time limit (minutes)" type="number" min="0" max="59" />
          </div>
          <p v-if="!errors.time_limit" class="mt-1.5 text-xs text-app-muted">Leave empty for no time limit.</p>
        </div>
        <AppInput v-model="form.instructions" :label="mustHaveScore ? 'Instructions' : 'Text'" :required="form.type === 'text'" :rows="hasQuestions ? 3 : 9" :maxlength="60000" :error="errors.instructions" class="sm:col-span-full" />
        <p v-if="isLocked" class="border-t border-app-line pt-5 text-sm text-app-muted sm:col-span-full">Students already answered this quiz, so its questions, answers and highest score can't change anymore.</p>
        <CourseQuizEditor v-else-if="hasQuestions" v-model:rows="quiz.rows" v-model:extra="quiz.extra" v-model:errors="errors" :is-matching="form.type === 'matching'" class="sm:col-span-full" />
        <div v-else class="sm:col-span-full">
          <AppField :label="old?.file ? 'Replace the file' : 'PDF or other file'" hint="PDF, Word, PowerPoint, Excel, pictures, audio, video or ZIP. Students see a PDF right on the page." :error="errors.file">
            <input type="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.txt,.csv,.jpg,.jpeg,.png,.gif,.webp,.mp3,.m4a,.wav,.mp4,.mov,.webm,.zip" class="app-file mt-1.5 w-full" @change="choose" />
          </AppField>
          <label v-if="old?.file && !file" class="mt-2 flex min-h-11 cursor-pointer items-center gap-3 text-sm"><input v-model="removeFile" type="checkbox" class="app-check" /><span class="min-w-0 break-words">Remove {{ old.file.name }}</span></label>
        </div>
      </div>
      <p v-else>{{ sectionTitle(course, old!) }}</p>

      <!-- What the class that is shown gets of it. -->
      <div v-if="inClass" role="group" :aria-labelledby="groupId" class="min-w-0 space-y-4" :class="canEdit ? 'max-lg:border-t max-lg:border-app-line max-lg:pt-6 lg:border-l lg:border-app-line lg:pl-6' : ''">
        <template v-if="willHaveScore">
          <CourseDueCalendar v-model="plan.due_at" class="max-w-md" />
          <AppInput v-model="plan.due_at" label="Due date and time" :required="plan.is_given" type="datetime-local" :error="errors.due_at" />
        </template>
        <div>
          <h3 :id="groupId" class="break-words text-[0.8125rem] font-semibold">For class {{ inClass.code }}</h3>
          <p v-if="course.classes.length > 1" class="mt-0.5 text-xs text-app-muted">You give it to each class separately, with its own due date.</p>
        </div>
        <AppSwitch v-model="plan.is_given" label="Give it to students now" hint="Turn this off if it isn't ready yet. Students don't see it until you turn this on." :error="errors.is_given" />
        <AppSwitch v-if="willHaveScore" v-model="plan.allow_late" label="Accept late work" hint="Turn this off to stop students from submitting after the due date." />
      </div>
      <p v-else class="border-t border-app-line pt-5 text-sm text-app-muted">Every class gets this section. Students see it once their teacher gives it to them.</p>
    </div>
  </AppForm>
</template>
