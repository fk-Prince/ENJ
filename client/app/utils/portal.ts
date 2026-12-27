import type { CourseStatus, OwnClass, OwnEnrollment } from '~/api/types';
import type { IconName } from '~/components/app/Icon.vue';

/** One time a class meets, ready to show. */
export interface ClassTime {
  key: string;
  title: string;
  code: string;
  day: string;
  hours: string;
  room: string;
  teacher: string;
  photo: OwnClass['teacher_photo'];
}

const timeOf = (item: OwnClass) => ({
  title: item.course.title, code: `${item.course.code}, ${item.code}`, teacher: item.teacher ?? 'No teacher yet', photo: item.teacher_photo,
});

/** Every time these classes meet, from Monday on. A class without a schedule comes last. Of one day (1 is Monday), or 0 for all. */
export const classTimes = (classes: OwnClass[], day = 0): ClassTime[] => [
  ...classes.flatMap((item) => item.schedules.filter((time) => !day || time.day === day).map((time) => ({ item, time })))
    .sort((a, b) => a.time.day - b.time.day || a.time.starts_at.localeCompare(b.time.starts_at))
    .map(({ item, time }) => ({
      ...timeOf(item), key: `${item.uuid} ${time.day} ${time.starts_at}`, day: DAY_NAMES[time.day - 1] ?? '', hours: timeRange(time.starts_at, time.ends_at), room: time.room ?? 'No room yet',
    })),
  ...(day ? [] : classes.filter(({ schedules }) => !schedules.length).map((item) => ({ ...timeOf(item), key: item.uuid, day: 'No day yet', hours: 'No time yet', room: 'No room yet' }))),
];

const DAYS_AHEAD = 7;
/** The first day after today with classes, in a term that is going on or comes next. */
export const nextClassDay = (enrollments: OwnEnrollment[], today: string) => enrollments.flatMap(({ term, classes }) => {
  const from = term.starts_on > today ? term.starts_on : addDays(today, 1);
  return Array.from({ length: DAYS_AHEAD }, (_, index) => addDays(from, index)).filter((date) => date <= term.ends_on && classes.some(({ schedules }) => schedules.some(({ day }) => day === weekday(date)))).slice(0, 1);
}).sort()[0];

/** The grade that was entered last, of all terms. */
export const latestGrade = (enrollments: OwnEnrollment[]) => enrollments.flatMap(({ classes }) => classes.flatMap(({ course, teacher, grades }) => grades.map((one) => ({ ...one, title: course.title, teacher }))))
  .filter((one): one is typeof one & { grade: number; graded_at: string } => one.grade !== null && !!one.graded_at)
  .sort((a, b) => b.graded_at.localeCompare(a.graded_at))[0];

/** "92.86", like on a report card. */
export const periodGrade = (grade: number) => grade.toFixed(2);

export const COURSE_STATUSES: Record<CourseStatus, { label: string; icon: IconName; color: string }> = {
  taken: { label: 'Taken', icon: 'done', color: 'text-app-link' },
  in_progress: { label: 'In progress', icon: 'clock', color: 'text-accent-600' },
  failed: { label: 'To take again', icon: 'warning', color: 'text-app-danger' },
  not_taken: { label: 'Not yet taken', icon: 'empty', color: 'text-app-muted' },
};
