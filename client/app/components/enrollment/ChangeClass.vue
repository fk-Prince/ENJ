<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { EnrollmentClass, OtherClass, TermEnrollment } from '~/api/types';

/** Puts someone who is enrolled in another class of the same course. */
const props = defineProps<{ enrollment: TermEnrollment; item: EnrollmentClass }>();
const emit = defineEmits<{ close: []; saved: [enrollment: TermEnrollment]; /** Someone else was faster. */ outdated: [message: string] }>();

const id = useId();
const user = useUser();
const url = `/api/term-enrollments/${props.enrollment.uuid}/classes`;
const others = shallowRef<OtherClass[]>();
const loadError = shallowRef<unknown>();
const load = async () => {
  loadError.value = undefined;
  try {
    others.value = await loadData<OtherClass[]>(`${url}/${props.item.uuid}/others`);
    if (others.value.some(({ uuid, overlaps }) => uuid === chosen.value && overlaps)) chosen.value = '';
  } catch (error) {
    loadError.value = error;
  }
};
onMounted(load);

const chosen = ref('');
const { saving, message, errors, submit } = useForm();
const problem = useFieldError(() => errors.value.class_uuid, () => chosen.value);
/** Names a class with places, next to a full one that is chosen. */
const note = (item: OtherClass) => (item.uuid === chosen.value ? otherPlaces('Class', item, (others.value ?? []).filter(({ overlaps }) => !overlaps), placesLeft) : '');

const save = async () => {
  let saved: TermEnrollment | undefined;
  const done = await submit(async () => {
    if (!chosen.value) throw new ApiError('Choose a class.', { errors: { class_uuid: ['Choose a class.'] } });
    try {
      saved = (await apiRequest<{ data: TermEnrollment }>(`${url}/${props.item.uuid}`, 'PUT', { class_uuid: chosen.value })).data;
    } catch (error) {
      if (!(error instanceof ApiError) || ![404, 409].includes(error.status ?? 0)) throw error;
      emit('outdated', error.message);
    }
  });
  if (!done || !saved) {
    // Its time may have changed since the list was loaded.
    if (!done && chosen.value) void load();
    return;
  }
  const now = saved.classes?.find(({ uuid }) => uuid === chosen.value);
  useToast().success(`${saved.name} is now in ${className(props.item.course, now?.code ?? '')}.`, now && scheduleText(now.schedules));
  emit('saved', saved);
};
</script>

<template>
  <AppForm v-if="!others || others.length" title="Change class" button="Change class" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <div class="min-w-0 text-sm sm:col-span-full">
      <p class="break-words font-medium">{{ item.course.title }}</p>
      <p class="mt-0.5 break-words text-app-muted">Now in class {{ item.code }}: {{ scheduleText(item.schedules) }}</p>
      <AppLoad :data="others" :error="loadError" what="the other classes" class="mt-4" @retry="load">
        <fieldset :aria-describedby="problem ? `${id}-problem` : undefined">
          <legend class="app-label">Move to<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span></legend>
          <div class="mt-2 space-y-2">
            <div v-for="other in others" :key="other.uuid">
              <label class="flex min-h-11 items-start gap-3 rounded-lg border-[1.5px] px-4 py-2.5 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/50" :class="chosen === other.uuid ? 'cursor-pointer border-primary-500 bg-primary-500/10' : other.overlaps ? 'cursor-not-allowed border-app-line bg-app-bg text-app-muted' : problem ? 'cursor-pointer border-app-danger bg-app-bg' : 'cursor-pointer border-app-line bg-app-bg hover:bg-app-raised'">
                <input v-model="chosen" type="radio" :name="`${id}-class`" :value="other.uuid" class="app-check mt-0.5 disabled:cursor-not-allowed disabled:opacity-60" :disabled="!!other.overlaps" :aria-invalid="!!problem || undefined" :aria-describedby="other.overlaps ? `${id}-${other.uuid}` : undefined" />
                <span class="grid min-w-0 flex-1 gap-x-4 gap-y-1 break-words sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
                  <span class="min-w-0"><span class="font-medium">Class {{ other.code }}</span><span class="block text-app-muted">{{ other.teacher ?? 'No teacher yet' }}</span><span v-if="placesLeft(other)" class="block tabular-nums text-app-muted">{{ placesText(placesLeft(other)!) }}</span></span>
                  <EnrollmentTimes :schedules="other.schedules" />
                </span>
                <CourseFullBadge v-if="isClassFull(other)" />
              </label>
              <p v-if="other.overlaps" :id="`${id}-${other.uuid}`" class="mt-1.5 text-pretty text-xs">{{ other.overlaps }}</p>
              <p v-else-if="note(other)" role="status" class="mt-1.5 text-pretty">{{ note(other) }}</p>
            </div>
          </div>
          <p v-if="problem" :id="`${id}-problem`" class="mt-1.5 text-xs text-app-danger">{{ problem }}</p>
        </fieldset>
      </AppLoad>
    </div>
  </AppForm>
  <AppDialog v-else title="Change class" @close="$emit('close')">
    <p class="text-pretty leading-relaxed text-app-muted">{{ item.course.title }} has no other class in {{ enrollment.term.name }} at {{ enrollment.school.name }}. {{ isAdminRole(user?.role) ? 'Add one on the Classes page first.' : 'An admin can add one on the Classes page.' }}</p>
    <template #buttons><button type="button" class="app-button !px-6" @click="$emit('close')">Close</button></template>
  </AppDialog>
</template>
