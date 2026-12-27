import { ApiError, BaseService } from '~/api/BaseService';
import type { HttpMethod } from '~/api/BaseService';

/** Calls the API. When the login has ended in the meantime, it opens the login popup. */
export const apiRequest = async <T>(url: string, method: HttpMethod = 'GET', params: object = {}): Promise<T> => {
  const nuxt = useNuxtApp();
  try {
    return await new BaseService().request<T>(url, method, params);
  } catch (error) {
    if (import.meta.client && error instanceof ApiError && error.status === 401) {
      await nuxt.runWithContext(() => {
        useUser().value = null;
        return navigateTo('/?login=ended');
      });
    }
    throw error;
  }
};

/**
 * For pages and lists. Nuxt hides what kind of error it was when the page is made on the server,
 * unless it is one of its own errors. AppLoad needs to know, for example when something was removed.
 */
export const loadData = async <T>(url: string, params: object = {}) => {
  try {
    return (await apiRequest<{ data: T }>(url, 'GET', params)).data;
  } catch (error) {
    throw createError({ statusCode: (error instanceof ApiError && error.status) || 503, message: errorText(error) });
  }
};

export const errorText = (error: unknown) =>
  error instanceof ApiError ? error.message : 'Something went wrong. Please try again.';
