import type { ClassSchedule, Room } from '~/api/types';

/** One time in the form of a class. It can be on several days, while the API has an entry for each day. */
export interface ScheduleRow {
  key: string;
  days: number[];
  starts_at: string;
  /** Empty: no room. */
  room_uuid: string;
}

/** The most entries a class can have. */
export const MAX_SCHEDULES = 14;

/** Days with the same time and room are one row. */
export const scheduleRows = (schedules: ClassSchedule[] = []): ScheduleRow[] => {
  const rows = new Map<string, ScheduleRow>();
  for (const { day, starts_at, room_uuid } of [...schedules].sort((a, b) => a.day - b.day || a.starts_at.localeCompare(b.starts_at))) {
    const same = `${starts_at} ${room_uuid ?? ''}`;
    const row = rows.get(same);
    if (row) row.days.push(day);
    else rows.set(same, { key: newKey(), days: [day], starts_at, room_uuid: room_uuid ?? '' });
  }
  return [...rows.values()];
};

/** An entry for each day, in the order of the rows. A row without days is sent too, so it isn't lost silently. */
export const scheduleEntries = (rows: ScheduleRow[]) => rows.flatMap(({ days, starts_at, room_uuid }) =>
  (days.length ? [...days].sort() : [null]).map((day) => ({ day, starts_at, room_uuid: room_uuid || null })));

/** The server says a room can't be used then. */
export const hasRoomProblem = (errors: Record<string, string>) => Object.keys(errors).some((name) => name.endsWith('.room_uuid'));

/** How many times a week the class meets: every chosen day of all rows. */
export const meetingCount = (rows: ScheduleRow[]) => rows.reduce((sum, { days }) => sum + days.length, 0);
/** How long each time takes. The units are the hours of a week, split evenly in whole minutes, like the server does. */
export const meetingMinutes = (units: number, rows: ScheduleRow[]) => Math.round((units * 60) / Math.max(1, meetingCount(rows)));

const DAY_MINUTES = 24 * 60;
/** When a class that takes this many minutes ends. Null: after midnight, which can't be saved. */
export const classEnd = (startsAt: string, minutes: number) => {
  const [hour = 0, minute = 0] = startsAt.split(':').map(Number);
  const end = hour * 60 + minute + minutes;
  return end < DAY_MINUTES ? [Math.floor(end / 60), end % 60].map((part) => String(part).padStart(2, '0')).join(':') : null;
};

/** What uses a room at the time of this row, or nothing. The class itself doesn't count. */
export const roomUse = (room: Room, { days, starts_at }: ScheduleRow, minutes: number | undefined, classId?: string) => {
  if (!starts_at || !minutes) return undefined;
  const ends = classEnd(starts_at, minutes) ?? '24:00';
  return room.times.find((time) => time.class.uuid !== classId && days.includes(time.day) && time.starts_at < ends && starts_at < time.ends_at);
};
