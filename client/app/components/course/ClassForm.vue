<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { ClassRow, Course, CourseClass, User } from '~/api/types';

/** Adds or edits a class of a course. The teacher can be chosen later. Without a course, that is chosen here too. */
const props = defineProps<{ course?: string; item: (CourseClass & Partial<Pick<ClassRow, 'course'>>) | null }>();
const emit = defineEmits<{ close: []; saved: [item: CourseClass] }>();

const old = props.item;
const form = reactive({ course: props.course ?? '', year: null as number | null, term_uuid: old?.term.uuid ?? '', school_uuid: old?.school?.uuid ?? '', teacher_uuid: old?.teacher?.uuid ?? '', max_students: (old?.max_students ?? null) as number | string | null });
const schedules = ref(scheduleRows(old?.schedules));
/** Its students were enrolled for this term and school. */
const isFixed = !!old?.students_count;
const YEARS = [1, 2, 3, 4, 5, 11, 12].map((year) => ({ value: year, label: yearLabel(year) }));
const mustChooseCourse = !old && !props.course;

const { terms, load: loadTerms, currentTerm } = useTerms();
const { schools, load: loadSchools, hasMany } = useSchools();
const courses = ref<Course[]>([]);
const teachers = ref<User[]>([]);
const ready = ref(false);
const { saving, message, errors, submit } = useForm();

const findTeachers = async () => {
  const school = form.school_uuid;
  const found = hasMany.value && !school ? [] : await loadTeachers(hasMany.value ? school : undefined);
  if (school === form.school_uuid) teachers.value = found.filter((person) => person.is_active);
};
onMounted(async () => {
  try {
    await Promise.all([loadTerms(), loadSchools()]);
    form.term_uuid ||= currentTerm.value?.uuid ?? '';
    // Its units are the hours of the class in a week.
    if (!old?.course?.units) courses.value = await loadData<Course[]>('/api/courses');
    await findTeachers();
    ready.value = true;
  } catch (error) {
    message.value = errorText(error);
  }
});

const { rooms, error: roomsError, isLoading: isLoadingRooms, load: loadRooms, clear: clearRooms } = useClassRooms(schedules, () => ({ school: form.school_uuid, term: form.term_uuid }));
watch(() => ready.value && `${form.school_uuid} ${form.term_uuid}`, (now) => {
  if (now && !needsSchool.value) void loadRooms();
});
/** Empty, the class gets as many places as the smallest room has chairs. */
const maximumText = computed(() => {
  const [smallest] = rooms.value.filter(({ uuid }) => schedules.value.some((row) => row.room_uuid === uuid)).sort((a, b) => a.chairs.length - b.chairs.length);
  return smallest ? `${smallest.chairs.length}, the chairs of ${smallest.name}` : 'No maximum';
});
const chooseSchool = async (school: string) => {
  form.school_uuid = school;
  form.teacher_uuid = '';
  teachers.value = [];
  clearRooms();
  try {
    await findTeachers();
  } catch (error) {
    message.value = errorText(error);
  }
};

const units = computed(() => old?.course?.units ?? courses.value.find(({ uuid }) => uuid === (form.course || old?.course?.uuid))?.units);
/** What a free time has to fit. Null while something it depends on isn't chosen yet. */
const freeTime = computed(() => {
  const course = form.course || old?.course?.uuid || (props.course ?? '');
  if (!course || !ready.value || needsSchool.value) return null;
  const { term_uuid, school_uuid, year, teacher_uuid, max_students } = form;
  return { course, params: { class_uuid: old?.uuid ?? null, term_uuid: term_uuid || null, school_uuid: school_uuid || null, year, teacher_uuid: teacher_uuid || null, max_students: max_students === '' ? null : max_students } };
});
const courseItems = computed(() => courses.value.filter((course) => course.is_active).map((course) => ({ value: course.uuid, label: course.title, detail: course.code })));
/** A new class in a closed term would be of no use, but an old one stays where it is. */
const termItems = computed(() => terms.value.filter((term) => term.is_open || term.uuid === old?.term.uuid).map((term) => ({ value: term.uuid, label: term.name, detail: term.is_open ? undefined : 'Closed' })));
const schoolItems = computed(() => schools.value.map((school) => ({ value: school.uuid, label: school.name, detail: school.code })));
const teacherItems = computed(() => {
  const items = teachers.value.map((person) => ({ value: person.uuid, label: person.name, detail: person.email }));
  // The current teacher stays in the list, also when that account is inactive now.
  const current = old?.teacher;
  if (current && form.school_uuid === (old.school?.uuid ?? '') && !items.some((item) => item.value === current.uuid)) {
    items.unshift({ value: current.uuid, label: current.name, detail: 'Teaches this class now' });
  }
  return [{ value: '', label: 'Choose later' }, ...items];
});
const needsSchool = computed(() => hasMany.value && !form.school_uuid);
const teacherHint = computed(() => {
  if (!ready.value) return undefined;
  if (needsSchool.value) return 'Choose the school first.';
  return teacherItems.value.length === 1 ? `No teachers${hasMany.value ? ' in this school' : ''} yet. Add their account first.` : undefined;
});

const save = async () => {
  let saved: CourseClass | undefined;
  const done = await submit(async () => {
    if (mustChooseCourse && !form.course) throw new ApiError('Choose a course.', { errors: { course: ['Choose a course.'] } });
    const { course, year, teacher_uuid, term_uuid, school_uuid, max_students } = form;
    const data = { teacher_uuid, max_students: max_students === '' ? null : max_students, schedules: scheduleEntries(schedules.value), ...(old ? {} : { year }), ...(isFixed ? {} : { term_uuid, ...(hasMany.value ? { school_uuid } : {}) }) };
    saved = (await apiRequest<{ data: CourseClass }>(old ? `/api/classes/${old.uuid}` : `/api/courses/${course}/classes`, old ? 'PUT' : 'POST', data)).data;
  });
  if (done && saved) emit('saved', saved);
  // Someone else may have taken a room in the meantime.
  else if (hasRoomProblem(errors.value)) void loadRooms();
};
</script>

<template>
  <AppForm :title="old ? `Edit class ${old.code}` : 'Add class'" :saving="saving || !ready" :message="message" @close="$emit('close')" @save="save">
    <AppCombobox v-if="mustChooseCourse" v-model="form.course" label="Course" required search placeholder="Choose a course" :items="courseItems" :hint="ready && !courseItems.length ? 'No courses yet. Add one on the Courses page first.' : undefined" :error="errors.course" class="sm:col-span-full" />
    <AppCombobox v-if="!old" v-model="form.year" label="Year" required placeholder="Choose a year" :items="YEARS" :error="errors.year" />
    <AppCombobox v-model="form.term_uuid" label="Term" required :items="termItems" :disabled="isFixed" :hint="isFixed ? 'This class has students, so it stays in this term.' : ready && !termItems.length ? 'No open term yet. Add one on the Terms page first.' : undefined" :error="errors.term_uuid" />
    <AppCombobox v-if="hasMany" :model-value="form.school_uuid" label="School" required search placeholder="Choose a school" :items="schoolItems" :disabled="isFixed" :hint="isFixed ? 'This class has students, so it stays in this school.' : undefined" :error="errors.school_uuid" @update:model-value="chooseSchool" />
    <AppCombobox v-model="form.teacher_uuid" label="Teacher" search :items="teacherItems" :disabled="needsSchool" :hint="teacherHint" :error="errors.teacher_uuid" :class="hasMany === !!old ? 'sm:col-span-full' : ''" />
    <CourseScheduleRows
      v-model="schedules"
      :errors="errors"
      :units="units"
      :rooms="rooms"
      :rooms-error="roomsError"
      :room-state="needsSchool ? 'no-school' : ready && !isLoadingRooms ? 'ready' : 'loading'"
      :class-id="old?.uuid"
      :before="old?.schedules"
      class="sm:col-span-full"
      :free-time="freeTime"
      :none="old ? (old.term.is_open ? 'A free time and room is chosen when someone is enrolled.' : '') : 'A free time and room is chosen for this class when you save.'"
      @retry="loadRooms"
    />
    <AppInput v-model="form.max_students" label="Maximum students" type="number" min="1" max="500" :placeholder="maximumText" :error="errors.max_students" />
    <p v-if="!old" class="text-sm text-app-muted sm:col-span-full">After saving, enroll its students and open the class to give them sections of the modules. The modules are the same for every class.</p>
  </AppForm>
</template>
