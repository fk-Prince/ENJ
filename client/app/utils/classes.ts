import type { CourseClass, DueActivity, TermBrief } from '~/api/types';

export const teacherNames = (classes: CourseClass[]) => [...new Set(classes.flatMap((item) => (item.teacher ? [item.teacher.name] : [])))].join(', ');

/** "General Mathematics - 11A". The code alone doesn't say which course it is. */
export const className = (course: { title: string } | undefined, code: string) => `${course?.title ?? ''} - ${code}`;

/** "1 class", "2 classes" */
export const counted = (count: number, one: string, many: string) => `${count} ${count === 1 ? one : many}`;
/** "CSS-NC2, 2 classes, 34 students" */
export const classesLine = (code: string, classes: CourseClass[]) => [
  code,
  ...(classes.length ? [counted(classes.length, 'class', 'classes'), counted(classes.reduce((sum, item) => sum + (item.students_count ?? 0), 0), 'student', 'students')] : []),
].join(', ');

/** The classes of each term. The API sends the newest term first, open terms come before closed ones. */
export const classesByTerm = (classes: CourseClass[]) => {
  const groups = new Map<string, { term: TermBrief; classes: CourseClass[] }>();
  for (const item of classes) {
    const group = groups.get(item.term.uuid) ?? { term: item.term, classes: [] };
    group.classes.push(item);
    groups.set(item.term.uuid, group);
  }
  return [...groups.values()].sort((a, b) => Number(b.term.is_open) - Number(a.term.is_open));
};

/** Why a student can only look at a class. Empty when they can work in it. */
export const onlyLooking = (item: CourseClass | null | undefined) => {
  if (item?.can_work !== false) return '';
  return item.term.is_open
    ? "This isn't your newest class of this course, so you can look at it but not submit or finish anything."
    : `${item.term.name} is closed. You can look at everything, but not submit or finish anything.`;
};

export const removeClassText = (name: string) => `${name} and its due dates will be gone. The modules stay in the course. A class that still has students can't be removed.`;

/** Where the office puts students in a class. */
export const enrollPath = (uuid: string) => `/admin/enrollment/classes?class=${shortId(uuid)}`;

/** The same section is due once for each class, so its id alone is not enough. */
export const dueKey = (item: Pick<DueActivity, 'uuid' | 'class'>) => `${item.uuid} ${item.class?.uuid ?? ''}`;
