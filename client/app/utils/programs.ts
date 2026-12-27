import type { User } from '~/api/types';

export type Level = NonNullable<User['level']>;

/** What students can be in, with the years of each. */
export const PROGRAMS: { value: Level; label: string; years: number[] }[] = [
  { value: 'senior_high', label: 'Senior high school', years: [11, 12] },
  { value: 'college', label: 'College', years: [1, 2, 3, 4, 5] },
  { value: 'tech_voc', label: 'Tech-voc', years: [] },
];

export const levelLabel = (level: Level) => PROGRAMS.find((item) => item.value === level)?.label ?? '';

export const yearLabel = (year: number) => (year > 10 ? `Grade ${year}` : `${['1st', '2nd', '3rd', '4th', '5th'][year - 1]} year`);
