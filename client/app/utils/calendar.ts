import type { CourseBrief, DueActivity } from '~/api/types';

export interface CalendarItem {
  /** Different for each class, unlike the uuid. */
  key: string;
  uuid: string;
  title: string;
  /** School day as YYYY-MM-DD. */
  date: string;
  time: string;
  hour: number;
  course: CourseBrief;
  class?: { uuid: string; code: string };
  color: string;
  isDone: boolean;
}

const COLORS = ['bg-course-1', 'bg-course-2', 'bg-course-3', 'bg-course-4', 'bg-course-5', 'bg-course-6', 'bg-course-7', 'bg-course-8'];
export const courseColor = (index: number) => COLORS[Math.max(index, 0) % COLORS.length]!;

export const calendarItem = (activity: DueActivity, courses: CourseBrief[]): CalendarItem => ({
  key: dueKey(activity),
  uuid: activity.uuid,
  title: activity.title,
  date: schoolDate(activity.due_at),
  time: `Due ${schoolTime(activity.due_at)}`,
  hour: Number(schoolDateTime(activity.due_at).slice(11, 13)),
  course: activity.course!,
  class: activity.class,
  color: courseColor(courses.findIndex((course) => course.uuid === activity.course?.uuid)),
  isDone: !!activity.submission,
});
