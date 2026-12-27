<script setup lang="ts">
import { ApiError } from '~/api/BaseService';
import type { Award, Course, Person } from '~/api/types';

const props = defineProps<{ award: Award | null }>();
const emit = defineEmits<{ close: []; saved: [] }>();

const award = props.award;
const form = reactive({ title: award?.title ?? '', description: award?.description ?? '', course_uuid: award?.course?.uuid ?? '' });
const students = ref<Person[]>([]);
const { data: courses } = useApi<Course[]>('/api/courses');
const { saving, message, errors, submit } = useForm();

const save = async () => {
  const data = { ...form, course_uuid: form.course_uuid || null };
  const done = await submit(async () => {
    if (award) return apiRequest(`/api/awards/${award.uuid}`, 'PUT', data);
    if (!students.value.length) throw new ApiError('Choose at least one student.');
    // Students who got it are taken off the list, so trying again after an error can't give it twice.
    for (const student of [...students.value]) {
      await apiRequest('/api/awards', 'POST', { ...data, student_uuid: student.uuid });
      students.value = students.value.filter((item) => item.uuid !== student.uuid);
    }
  });
  if (done) emit('saved');
};
</script>

<template>
  <AppForm :title="award ? `Edit award of ${award.student.name}` : 'Give an award'" :button="award ? 'Save' : 'Give award'" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <div class="space-y-5" :class="award ? 'sm:col-span-full' : ''">
      <AppInput v-model="form.title" label="Award name" required :maxlength="100" placeholder="Perfect attendance" :error="errors.title" />
      <AppInput v-model="form.description" label="Reason" :maxlength="200" :error="errors.description" />
      <AppCombobox v-model="form.course_uuid" label="Course" search placeholder="No course" :items="[{ value: '', label: 'No course' }, ...(courses ?? []).map((course) => ({ value: course.uuid, label: course.title, detail: course.code }))]" :error="errors.course_uuid" />
    </div>
    <PeoplePicker v-if="!award" v-model="students" label="Students" role="student" />
  </AppForm>
</template>
