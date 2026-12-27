<script setup lang="ts">
import type { Activity, Submission, User } from '~/api/types';

/** For the teacher and admins: open what students of a class submitted, grade it and write comments. Also to who didn't submit yet. */
const props = defineProps<{ activity: Activity; inClass?: string }>();
const { data, error, refresh } = useApi<Submission[]>(`/api/activities/${props.activity.uuid}/submissions${props.inClass ? `?class=${props.inClass}` : ''}`);
const { data: students, error: studentsError, refresh: refreshStudents } = useApi<User[]>(`/api/classes/${props.inClass}/students`, !!props.inClass);
const waiting = computed(() => (students.value ?? []).filter((student) => !data.value?.some((item) => item.student?.uuid === student.uuid)));
</script>

<template>
  <AppLoad :data="data" :error="error" :what="isQuiz(activity.type) ? 'the answers' : 'the files'" @retry="refresh()">
    <ul v-if="data?.length" class="divide-y divide-app-line">
      <li v-for="item in data" :key="item.uuid"><CourseGrade :key="`${item.uuid} ${item.number}`" :submission="item" :activity="activity" /><CourseQuizAnswers v-if="item.quiz_result && activity.quiz" :questions="activity.quiz.questions" :result="item.quiz_result" /><CourseStudentComments v-if="item.student" :activity="activity" :student="item.student" :in-class="inClass" class="pb-4" /></li>
    </ul>
    <p v-else class="text-sm text-app-muted">{{ isQuiz(activity.type) ? 'Nobody has answered this quiz yet.' : 'Nobody has submitted a file yet.' }}</p>
    <!-- Before the class has the section, its students can't see comments. -->
    <AppLoad v-if="inClass && activity.given_at" :data="students" :error="studentsError" what="the students" @retry="refreshStudents()">
      <section v-if="waiting.length" class="mt-4 border-t border-app-line pt-4">
        <h3 class="font-semibold">{{ isQuiz(activity.type) ? 'Not answered yet' : 'Not submitted yet' }}</h3>
        <ul class="mt-1 divide-y divide-app-line">
          <li v-for="student in waiting" :key="student.uuid" class="py-3 text-sm"><CourseStudentComments :activity="activity" :student="student" :in-class="inClass"><p class="min-w-0 break-words font-medium">{{ student.name }}</p></CourseStudentComments></li>
        </ul>
      </section>
    </AppLoad>
  </AppLoad>
</template>
