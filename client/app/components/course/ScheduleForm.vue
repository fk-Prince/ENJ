<script setup lang="ts">
import type { ClassRow, CourseClass } from '~/api/types';

/** Only the times and rooms of a class, for registrars. Admins change them with the rest of the class, see CourseClassForm. */
const props = defineProps<{ item: ClassRow }>();
const emit = defineEmits<{ close: []; saved: [item: CourseClass] }>();

const { item } = props;
const schedules = ref(scheduleRows(item.schedules));
const { rooms, error: roomsError, isLoading, load } = useClassRooms(schedules, () => ({ school: item.school?.uuid, term: item.term.uuid }));
onMounted(load);

const { saving, message, errors, submit } = useForm();
const save = async () => {
  let saved: CourseClass | undefined;
  const done = await submit(async () => {
    saved = (await apiRequest<{ data: CourseClass }>(`/api/classes/${item.uuid}/schedule`, 'PUT', { schedules: scheduleEntries(schedules.value) })).data;
  });
  if (done && saved) emit('saved', saved);
  // Someone else may have taken a room in the meantime.
  else if (hasRoomProblem(errors.value)) void load();
};
</script>

<template>
  <AppForm :title="`Schedule of ${className(item.course, item.code)}`" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <CourseScheduleRows
      v-model="schedules"
      :errors="errors"
      :units="item.course.units"
      :rooms="rooms"
      :rooms-error="roomsError"
      :room-state="isLoading ? 'loading' : 'ready'"
      :class-id="item.uuid"
      :before="item.schedules"
      :free-time="{ course: item.course.uuid, params: { class_uuid: item.uuid } }"
      none="A free time and room is chosen when someone is enrolled."
      class="sm:col-span-full"
      @retry="load"
    />
  </AppForm>
</template>
