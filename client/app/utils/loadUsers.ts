import type { User } from '~/api/types';

export type UserPage = Page<User>;

export const userPage = (params: { role?: string; search?: string; school?: string; page?: number }) =>
  apiRequest<UserPage>('/api/users', 'GET', params);

/** Every row of a list, not only the first page. */
export const loadAll = async <T>(url: string, params: Record<string, string | undefined> = {}) => {
  const rows: T[] = [];
  for (let page = 1, last = 1; page <= last; page++) {
    const result = await apiRequest<Page<T>>(url, 'GET', { ...params, page });
    rows.push(...result.data);
    last = result.meta.last_page;
  }
  return rows;
};

/** All teachers, or those of one school. */
export const loadTeachers = (school?: string) => loadAll<User>('/api/users', { role: 'teacher', school });
