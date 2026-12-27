import type { TitledDocument } from '~/api/types';

export const OTHER_DOCUMENT = 'Other';

export interface DocumentRow {
  key: string;
  title: string;
  /** Only when there is a list of types: one of those, or "Other" with its own title. */
  type?: string;
  expires_on?: string;
  /** Already saved. */
  old?: TitledDocument;
  /** New. */
  file?: File;
}

/** With a list of types, the rows also have a type and the day they expire. */
export const documentRows = (documents: TitledDocument[] = [], types?: string[]): DocumentRow[] => documents.map((old) => ({
  key: old.id, title: old.title, old,
  ...(types ? { type: types.includes(old.title) ? old.title : OTHER_DOCUMENT, expires_on: old.expires_on ?? '' } : {}),
}));

/** What the API wants: the ones that are there with their title, and which ones to remove. */
export const documentData = (rows: DocumentRow[], before: TitledDocument[] = []) => {
  const removed = before.filter(({ id }) => !rows.some((row) => row.old?.id === id)).map(({ id }) => id);
  return {
    ...(rows.length ? { documents: rows.map(({ title, old, file, expires_on }) => ({
      ...(old ? { id: old.id } : file ? { file } : {}), title, ...(expires_on === undefined ? {} : { expires_on: expires_on || null }),
    })) } : {}),
    ...(removed.length ? { removed_documents: removed } : {}),
  };
};
