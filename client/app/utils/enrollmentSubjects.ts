import type { ClassSchedule, EnrollmentClass, EnrollmentSubjects, PrintedEnrollment, SubjectProblem } from '~/api/types';

export type EarlierSubject = EnrollmentSubjects['earlier'][number];

/** The classes of each course, in the order they came in. */
export const classesByCourse = (classes: EnrollmentClass[]) => {
  const groups = new Map<string, { course: EnrollmentClass['course']; classes: EnrollmentClass[] }>();
  for (const item of classes) {
    const group = groups.get(item.course.uuid) ?? { course: item.course, classes: [] };
    group.classes.push(item);
    groups.set(item.course.uuid, group);
  }
  return [...groups.values()];
};

export const unitsOf = (classes: EnrollmentClass[]) => classes.reduce((sum, { course }) => sum + course.units, 0);

/** What is wrong with this one class. Too many units is about all of them together. */
export const problemsOfClass = (problems: SubjectProblem[], uuid: string) => problems.filter(({ kind, class_uuids }) => kind !== 'units' && class_uuids.includes(uuid));

/** All words have to be in there somewhere. */
export const isClassFound = ({ code, course, teacher }: EnrollmentClass, search: string) => {
  const text = `${course.code} ${course.title} ${code} ${teacher ?? ''}`.toLowerCase();
  return search.toLowerCase().split(/\s+/).every((word) => text.includes(word));
};

/** Right after each other is fine. */
const overlap = (some: ClassSchedule[], others: ClassSchedule[]) =>
  some.some((one) => others.some((other) => one.day === other.day && one.starts_at < other.ends_at && other.starts_at < one.ends_at));

/** Of the classes of one course: with places, and not at the same time as what is chosen already. */
export const bestClass = (classes: EnrollmentClass[], chosen: EnrollmentClass[]) => {
  const rank = (item: EnrollmentClass) => (isClassFull(item) ? 2 : 0) + (chosen.some((other) => overlap(item.schedules, other.schedules)) ? 1 : 0);
  return [...classes].sort((a, b) => rank(a) - rank(b))[0];
};

/** Of the sections that can still be chosen: with places, and with the fewest problems as far as they are known before the server checks it. */
export const bestSection = ({ sections, classes, courses, earlier }: EnrollmentSubjects) => {
  const full = courses.filter(({ is_full }) => is_full).map(({ uuid }) => uuid);
  const passed = earlier.filter(({ result }) => result === 'passed').map(({ course }) => course.uuid);
  return sections
    .map((section) => ({ section, own: classes.filter(({ uuid }) => section.class_uuids.includes(uuid)) }))
    .filter(({ own }) => !own.some(({ course }) => full.includes(course.uuid)))
    .map(({ section, own }) => ({
      section,
      problems: own.filter(({ course, schedules }, index) => passed.includes(course.uuid) || own.slice(index + 1).some((other) => overlap(schedules, other.schedules))).length,
    }))
    .sort((a, b) => Number(a.section.is_full) - Number(b.section.is_full) || a.problems - b.problems)[0]?.section;
};

/** The classes for AppTimetable. */
export const enrollmentTimes = (classes: NonNullable<PrintedEnrollment['classes']>) => classes.map(({ uuid, code, course, teacher, schedules }) => ({ uuid, code, title: course.title, teacher, schedules }));
