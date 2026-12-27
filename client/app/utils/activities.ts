import type { Activity, ActivityType, CourseDetails, Lesson } from '~/api/types';
import type { IconName } from '~/components/app/Icon.vue';

/** What a section of a module can be. */
export const ACTIVITY_TYPES: { value: ActivityType; label: string; icon: IconName; detail: string }[] = [
  { value: 'handout', label: 'Handout', icon: 'file', detail: 'A PDF or text to read, without a score' },
  { value: 'activity', label: 'Activity', icon: 'clipboard', detail: 'Submitted and scored' },
  { value: 'laboratory', label: 'Laboratory exercise', icon: 'flask', detail: 'Submitted and scored' },
  { value: 'task', label: 'Task performance', icon: 'award', detail: 'Submitted and scored' },
  { value: 'matching', label: 'Matching quiz', icon: 'match', detail: 'Drag answers to the questions, scored right away' },
  { value: 'multiple_choice', label: 'Multiple choice quiz', icon: 'choices', detail: 'Choose A, B, C or D, scored right away' },
  { value: 'text', label: 'Plain text', icon: 'text', detail: 'Text on the page, with a score if you want' },
];
export const activityType = (type: ActivityType) => ACTIVITY_TYPES.find((item) => item.value === type)!;

/** The teacher decides how often students can submit these. */
export const allowsMoreSubmissions = (type: ActivityType) => type === 'activity' || type === 'laboratory' || type === 'task';

/** Submitted after the due date. */
export const isLate = (item: Activity, submittedAt: string) => !!item.due_at && new Date(submittedAt) > new Date(item.due_at);
export const isPastDue = (item: Activity) => !!item.due_at && new Date(item.due_at).getTime() < Date.now();
/** The due date is over, and late work is not accepted. */
export const isClosed = (item: Activity) => !item.allow_late && isPastDue(item);
export const hasScore = (item: Activity) => item.max_score !== null;
/** Students submit a file for it. A quiz is answered on the page. */
export const takesFile = (item: Activity) => hasScore(item) && !isQuiz(item.type);

/** The number a student's next submission gets, from 1. */
const nextNumber = (item: Activity) => (item.submission?.number ?? 0) + 1;
/** Whether a student can submit something now, a new file or the one they saved. */
export const canSubmit = (item: Activity) => !isClosed(item) && nextNumber(item) <= item.max_submissions;
/** "Submission 1 of 2". Without the second number when the teacher allows fewer by now, and empty when there is only one anyway. */
export const submissionLabel = (number: number, allowed: number) => (number > allowed ? `Submission ${number}` : allowed > 1 ? `Submission ${number} of ${allowed}` : '');
/** What a student should know before they submit a file. */
export const submitNotes = (item: Activity) => [
  ...(item.max_submissions > 1 ? [`${submissionLabel(nextNumber(item), item.max_submissions)}.`] : []),
  ...(item.submission ? ['Your teacher grades the newest one.'] : []),
  ...(item.submission?.graded_at ? [`Your earlier score, ${item.submission.score} of ${item.max_score}, no longer counts once you submit this one.`] : []),
  ...(isPastDue(item) ? ['This is late, because the due date is over.'] : []),
];

/** "3 minutes", "1 hour 30 minutes" */
export const durationText = (minutes: number) => {
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  return [...(hours ? [counted(hours, 'hour', 'hours')] : []), ...(rest || !hours ? [counted(rest, 'minute', 'minutes')] : [])].join(' ');
};
/** "Dec 26, 2026, 3:00 PM", in school time. */
export const dateTimeText = (time: string) => `${formatDate(schoolDate(time), { month: 'short', day: 'numeric', year: 'numeric' })}, ${schoolTime(time)}`;

export const isDone = (item: Activity) => !!item.is_finished || !!item.submission;
export const scoreText = (item: Activity) => (item.submission?.graded_at ? `${item.submission.score}/${item.max_score}` : '');
/** The score in percent: a student's own, or the average of the class. Null while nothing is graded. */
export const scorePercent = (item: Activity) => {
  const score = item.submission === undefined ? item.score_avg : item.submission?.graded_at ? item.submission.score : null;
  return score === null || score === undefined || !item.max_score ? null : (score / item.max_score) * 100;
};
export const averageScore = (items: Activity[]) => {
  const scores = items.map(scorePercent).filter((score) => score !== null);
  return scores.length ? scores.reduce((sum, score) => sum + score, 0) / scores.length : null;
};
export const percentOf = (done: number, total: number) => (total ? Math.round((done / total) * 100) : 0);

export interface ModuleGroup {
  module: Lesson;
  title: string;
  items: Activity[];
}

/** "01" for the first module of the course. Its sections start with the same number. */
const withNumber = (course: CourseDetails, uuid: string | undefined, title: string) => {
  const index = course.lessons.findIndex((module) => module.uuid === uuid);
  return index < 0 ? title : `${String(index + 1).padStart(2, '0')} ${title}`;
};
export const moduleTitle = (course: CourseDetails, module: Lesson) => withNumber(course, module.uuid, module.title);
export const sectionTitle = (course: CourseDetails, item: Pick<Activity, 'title' | 'lesson_uuid'>) => withNumber(course, item.lesson_uuid, item.title);

/** The modules in order, each with its sections. */
export const moduleGroups = (course: CourseDetails): ModuleGroup[] =>
  course.lessons.map((module) => ({ module, title: moduleTitle(course, module), items: course.activities.filter((item) => item.lesson_uuid === module.uuid) }));
