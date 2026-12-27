/** Loads a list from the API. Components that ask for the same address share one request. */
export const useApi = <T>(url: string, immediate = true) =>
  useAsyncData(url, () => loadData<T>(url), {
    lazy: true,
    immediate,
    // Without this, every component that joins starts the request again.
    dedupe: 'defer',
  });
