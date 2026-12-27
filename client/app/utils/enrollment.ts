import type { ClassSchedule, EnrollmentStatus, Program, StudentType } from '~/api/types';

/** The ids are the names the server uses for the problems of each step. */
export const ENROLLMENT_STEPS = [
  { id: 'start', title: 'Enrollment' },
  { id: 'student', title: 'Student info' },
  { id: 'previous_school', title: 'Previous school' },
  { id: 'subjects', title: 'Subjects' },
  { id: 'documents', title: 'Documents' },
  { id: 'review', title: 'Review' },
] as const;
export const ENROLLMENT_REVIEW_STEP = 6;

export const STUDENT_TYPES: { value: StudentType; label: string; detail: string }[] = [
  { value: 'new', label: 'New student', detail: 'First time at ENJ' },
  { value: 'old', label: 'Old student', detail: 'Continues from last term' },
  { value: 'returnee', label: 'Returnee', detail: 'Comes back after a break' },
  { value: 'transferee', label: 'Transferee', detail: 'Comes from another school' },
];
export const studentTypeLabel = (type: StudentType) => STUDENT_TYPES.find(({ value }) => value === type)?.label ?? '';

/** Old students and returnees were here before. */
export const hasRecord = (type?: StudentType | '') => type === 'old' || type === 'returnee';

const STATUSES: Record<EnrollmentStatus, { label: string; badge: string }> = {
  draft: { label: 'Draft', badge: 'bg-app-raised text-app-ink' },
  pending: { label: 'Pending', badge: 'bg-accent-400 text-secondary-900' },
  returned: { label: 'Returned', badge: 'bg-danger-light text-danger' },
  approved: { label: 'For payment', badge: 'bg-secondary-100 text-secondary-800' },
  paid: { label: 'Paid', badge: 'bg-secondary-700 text-white' },
  enrolled: { label: 'Enrolled', badge: 'bg-primary-600 text-white' },
};
/** The name of a status, and the colors of its badge. */
export const enrollmentStatus = (status: EnrollmentStatus) => STATUSES[status];

const ORDINALS = ['1st', '2nd', '3rd'];
/** "Grade 11", "2nd year". Empty for tech-voc, which has no years. */
export const yearLevelText = (level: Program['level'], year: number | null) => {
  if (!year || level === 'tech_voc') return '';
  return level === 'senior_high' ? `Grade ${year}` : `${ORDINALS[year - 1] ?? `${year}th`} year`;
};

export const DAY_NAMES = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const clockParts = (time: string) => {
  const [hour = 0, minute = 0] = time.split(':').map(Number);
  return { text: `${hour % 12 || 12}:${String(minute).padStart(2, '0')}`, half: hour < 12 ? 'AM' : 'PM' };
};
/** "11:00 AM" */
export const clockTime = (time: string) => Object.values(clockParts(time)).join(' ');
/** "8:00-9:30 AM", "11:00 AM-1:00 PM" */
export const timeRange = (from: string, to: string) => {
  const [start, end] = [clockParts(from), clockParts(to)];
  return `${start.text}${start.half === end.half ? '' : ` ${start.half}`}-${end.text} ${end.half}`;
};
/** "Mon, Wed 8:00-9:30 AM" with its room. Days with the same time and room are together. */
export const scheduleGroups = (schedules: ClassSchedule[] = []) => {
  const groups = new Map<string, { days: string[]; time: string; room: string | null }>();
  for (const { day, starts_at, ends_at, room } of [...schedules].sort((a, b) => a.day - b.day || a.starts_at.localeCompare(b.starts_at))) {
    const time = timeRange(starts_at, ends_at);
    const group = groups.get(`${time} ${room ?? ''}`) ?? { days: [], time, room };
    group.days.push(DAY_NAMES[day - 1]?.slice(0, 3) ?? '');
    groups.set(`${time} ${room ?? ''}`, group);
  }
  return [...groups.values()].map(({ days, time, room }) => ({ when: `${days.join(', ')} ${time}`, room }));
};
/** "Mon, Wed 8:00-9:30 AM, Room 3" */
export const scheduleText = (schedules: ClassSchedule[] = []) =>
  scheduleGroups(schedules).map(({ when, room }) => [when, room].filter(Boolean).join(', ')).join('; ') || 'No schedule yet';
/** For a class without a schedule, before it is saved with a student. */
export const TIME_FOLLOWS = 'A free time and room is chosen when you save';

export const enrollmentPath = (uuid: string) => `/admin/enrollment/${shortId(uuid)}`;
/** The form, at one of its steps. Without one it opens at the first step that isn't saved yet. */
export const enrollmentEditPath = (uuid: string, step?: number) => `${enrollmentPath(uuid)}/edit${step ? `?step=${step}` : ''}`;

/** The year a school year starts in, of a day. It runs from June to May. */
export const schoolYearOf = (date: string) => Number(date.slice(0, 4)) - (Number(date.slice(5, 7)) >= 6 ? 0 : 1);
/** "2026-2027" */
export const schoolYearText = (year: number) => `${year}-${year + 1}`;
