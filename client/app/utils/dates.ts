/** Helpers for plain YYYY-MM-DD dates. They use UTC so the time zone can never shift the day. */
const parse = (date: string) => new Date(`${date}T00:00:00Z`);

export const addDays = (date: string, days: number) => {
  const result = parse(date);
  result.setUTCDate(result.getUTCDate() + days);
  return result.toISOString().slice(0, 10);
};

export const weekday = (date: string) => parse(date).getUTCDay();

export const formatDate = (date: string, options: Intl.DateTimeFormatOptions) =>
  parse(date).toLocaleDateString('en-US', { ...options, timeZone: 'UTC' });

/** The day in the Philippines, as YYYY-MM-DD, of a time sent by the API. */
export const schoolDate = (time: string) =>
  new Date(time).toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });

/** The time in the Philippines, like "11:59 PM". */
export const schoolTime = (time: string) =>
  new Date(time).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Manila' }).replace('\u202f', ' ');

/** The same moment for a date and time field, as YYYY-MM-DDTHH:MM in school time. */
export const schoolDateTime = (time: string) =>
  new Date(time).toLocaleString('sv-SE', { timeZone: 'Asia/Manila' }).slice(0, 16).replace(' ', 'T');

/** "5 seconds ago", "2 minutes ago", "yesterday". Only for parts that are not rendered on the server. */
export const timeAgo = (time: string) => {
  const format = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
  // The clock of this computer can be a little behind, and "0 seconds ago" reads strange.
  const seconds = Math.min(Math.round((new Date(time).getTime() - Date.now()) / 1000), -1);
  if (seconds > -60) return format.format(seconds, 'second');
  const minutes = Math.ceil(seconds / 60);
  if (minutes > -60) return format.format(minutes, 'minute');
  if (minutes > -60 * 24) return format.format(Math.round(minutes / 60), 'hour');
  return format.format(Math.round(minutes / 60 / 24), 'day');
};

export const relativeDay = (date: string, today: string) => {
  if (date === today) return 'Today';
  if (date === addDays(today, 1)) return 'Tomorrow';
  return formatDate(date, { weekday: 'short', month: 'short', day: 'numeric' });
};

/** For days that are over: "today", "yesterday" or "Tue, Dec 22". */
export const sinceDay = (date: string, today: string) => {
  if (date === today) return 'today';
  return date === addDays(today, -1) ? 'yesterday' : relativeDay(date, today);
};

/** "December 26, 2026", in school time. */
export const longDate = (time: string) =>
  formatDate(schoolDate(time), { month: 'long', day: 'numeric', year: 'numeric' });

/** "June 3, 2026", of a day like "2026-06-03". */
export const fullDate = (date: string) => formatDate(date, { month: 'long', day: 'numeric', year: 'numeric' });

export const firstOfMonth = (date: string) => `${date.slice(0, 7)}-01`;

/** The first day of the month before (-1) or after (1) this one. */
export const moveMonth = (date: string, step: 1 | -1) =>
  firstOfMonth(addDays(firstOfMonth(date), step > 0 ? 31 : -1));

export const weekDays = (date: string) => {
  const start = addDays(date, -weekday(date));
  return Array.from({ length: 7 }, (_, index) => addDays(start, index));
};

/** All days of the weeks this month is in. With `weeks` it always has that many. */
export const monthDays = (date: string, weeks?: number) => {
  const first = firstOfMonth(date);
  const start = addDays(first, -weekday(first));
  const length = Number(addDays(moveMonth(first, 1), -1).slice(8));
  const count = weeks ?? Math.ceil((weekday(first) + length) / 7);
  return Array.from({ length: count * 7 }, (_, index) => addDays(start, index));
};

/** "Jun 1, 2026 to Mar 31, 2027" */
export const dateRange = (from: string, to: string) => {
  const day = (date: string) => formatDate(date, { month: 'short', day: 'numeric', year: 'numeric' });
  return `${day(from)} to ${day(to)}`;
};
