import type { RoomTime } from '~/api/types';

/** The most rows, and the most chairs beside each other. */
export const MAX_ROOM_SIDE = 20;

/** The rooms of one school, or the schools to choose from. */
export const roomsPath = (schoolUuid?: string) => `/admin/rooms${schoolUuid ? `?school=${shortId(schoolUuid)}` : ''}`;
export const roomPath = (uuid?: string, page = '') => `/admin/rooms/${shortId(uuid)}${page && `/${page}`}`;

/** The place of a chair, counted from the front left: "2-5" is the fifth of the second row. */
export const placeOf = (row: number, column: number) => `${row}-${column}`;
export const placeParts = (place: string) => place.split('-').map(Number) as [number, number];

/** From the front to the back, and from left to right. Places outside the room are left out. */
export const sortChairs = (chairs: string[], rows = MAX_ROOM_SIDE, columns = MAX_ROOM_SIDE) => chairs
  .map(placeParts)
  .filter(([row, column]) => row <= rows && column <= columns)
  .sort(([rowA, columnA], [rowB, columnB]) => rowA - rowB || columnA - columnB)
  .map(([row, column]) => placeOf(row, column));

/** The first places of a room, row after row from the front. */
export const chairsFromFront = (count: number, columns: number) =>
  Array.from({ length: count }, (_, index) => placeOf(Math.floor(index / columns) + 1, (index % columns) + 1));

/** The number of each chair. The API keeps them in this order. */
export const chairNumbers = (chairs: string[]) => new Map(chairs.map((place, index) => [place, index + 1]));

/** "Ground floor", "Floor 2". Empty when nobody said which one. */
export const floorText = (floor: number | null) => {
  if (floor === null) return '';
  return floor ? `Floor ${floor}` : 'Ground floor';
};

const minutesOf = (time: string) => {
  const [hour = 0, minute = 0] = time.split(':').map(Number);
  return hour * 60 + minute;
};
/** "12 hours", "1.5 hours". Empty when no class uses it. */
export const weeklyHours = (times: RoomTime[]) => {
  const hours = times.reduce((sum, { starts_at, ends_at }) => sum + minutesOf(ends_at) - minutesOf(starts_at), 0) / 60;
  return hours ? counted(Math.round(hours * 100) / 100, 'hour', 'hours') : '';
};

/** The classes in a room, for AppTimetable. Its own name isn't said again at every time. */
export const roomClasses = (times: RoomTime[]) => {
  const classes = new Map<string, { uuid: string; code: string; title: string; teacher: string | null; schedules: Pick<RoomTime, 'day' | 'starts_at' | 'ends_at'>[] }>();
  for (const { day, starts_at, ends_at, class: { uuid, code }, course, teacher } of times) {
    const item = classes.get(uuid) ?? { uuid, code, title: course.title, teacher, schedules: [] };
    item.schedules.push({ day, starts_at, ends_at });
    classes.set(uuid, item);
  }
  return [...classes.values()];
};
