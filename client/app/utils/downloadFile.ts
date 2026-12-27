/** Fetches something private with the login cookie. */
export const fetchFrom = (url: string) =>
  $fetch<Blob>(url, {
    baseURL: useSite().api,
    credentials: 'include',
    responseType: 'blob',
  });
export const fetchFile = (uuid: string) => fetchFrom(`/api/files/${uuid}/download`);

/** Saves something on this computer. */
export const saveFile = (content: Blob, name: string) => {
  const url = URL.createObjectURL(content);
  Object.assign(document.createElement('a'), { href: url, download: name }).click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
};

/** Saves a file on this computer under its own name. */
export const downloadFile = async (file: { uuid: string; name: string }) => saveFile(await fetchFile(file.uuid), file.name);
