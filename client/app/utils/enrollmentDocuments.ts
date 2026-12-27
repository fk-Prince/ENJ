import type { TermEnrollment, TitledDocument } from '~/api/types';

/** A document of an enrollment in the form: a file, or the day it will be brought. */
export interface PaperRow {
  /** Stays the same while the form is open, errors are kept by it. */
  key: string;
  title: string;
  isRequired: boolean;
  /** Already saved. */
  old?: TitledDocument;
  /** The saved one goes away when the form is saved. */
  isRemoved: boolean;
  /** New, instead of the saved one if there is one. */
  file?: File;
  /** Whether it can come later. Others are only added with their file. */
  canFollow: boolean;
  follows: boolean;
  due_on: string;
}
type Papers = Pick<TermEnrollment, 'documents' | 'to_follow' | 'required_documents'>;

const MB = 1024 * 1024;
export const PAPER_LIMIT = 20;
const FILE_LIMIT = 35;
const TOTAL_LIMIT = 50;
const PAPER_TYPES = ['.pdf', '.doc', '.docx', '.xls', '.xlsx', '.jpg', '.jpeg', '.png', '.webp'];
export const PAPER_ACCEPT = PAPER_TYPES.join();
export const PAPER_HINT = `PDF, Word, Excel, JPG, PNG or WebP, up to ${FILE_LIMIT} MB each.`;

const isSameTitle = (one: string, other: string) => one.toLowerCase() === other.toLowerCase();
export const hasPaper = (row: PaperRow) => !!row.file || (!!row.old && !row.isRemoved);

/** Every required document has a row, the others come after them. */
export const paperRows = ({ documents = [], to_follow: later = [], required_documents: required = [] }: Papers): PaperRow[] => {
  const others = [...documents];
  const row = (key: string, title: string, more: Partial<PaperRow>): PaperRow => ({ key, title, isRequired: false, isRemoved: false, canFollow: false, follows: false, due_on: '', ...more });
  return [
    ...required.map((title) => {
      const place = others.findIndex((item) => isSameTitle(item.title, title));
      const old = place < 0 ? undefined : others.splice(place, 1)[0];
      const due_on = later.find((item) => isSameTitle(item.title, title))?.due_on ?? '';
      return row(`required ${title}`, title, { isRequired: true, canFollow: true, old, follows: !old && !!due_on, due_on });
    }),
    ...others.map((old) => row(old.id, old.title, { old })),
    // Was required for another type of student.
    ...later.filter(({ title }) => ![...required, ...documents.map((item) => item.title)].some((known) => isSameTitle(known, title)))
      .map(({ title, due_on }) => row(`later ${title}`, title, { canFollow: true, follows: true, due_on })),
  ];
};

/** The rows changed on the server: what was filled in here and isn't saved yet moves along. */
export const movePapers = (fresh: PaperRow[], before: PaperRow[]) => {
  const rows = fresh.map((row) => {
    const mine = before.find(({ key }) => key === row.key);
    if (!mine) return row;
    return { ...row, title: mine.title, file: mine.file, isRemoved: mine.isRemoved && mine.old?.id === row.old?.id, ...(row.old ? {} : { follows: mine.follows, due_on: mine.due_on }) };
  });
  const lost = before.filter(({ key, file, canFollow, old }) => !fresh.some((row) => row.key === key) && (file || (!canFollow && !old)));
  return [...rows, ...lost.map((row) => ({ ...row, key: newKey(), isRequired: false, canFollow: false, follows: false, old: undefined, isRemoved: false }))];
};

const problemKey = (key: string, part: string) => `rows.${key}.${part}`;

/** What is missing, before anything is sent. */
export const paperProblems = (rows: PaperRow[], saved: Papers, today: string): Record<string, string> => Object.fromEntries(rows.flatMap((row) => {
  const { key, title, file, canFollow, follows, due_on } = row;
  const problems: [string, string][] = [];
  const add = (part: string, text: string) => problems.push([problemKey(key, part), text]);
  if (!title.trim()) add('title', 'Enter the name of the document.');
  if (file && !PAPER_TYPES.some((type) => file.name.toLowerCase().endsWith(type))) add('file', 'Choose a PDF, Word, Excel, JPG, PNG or WebP file.');
  else if (file && file.size > FILE_LIMIT * MB) add('file', `This file is too big. The limit is ${FILE_LIMIT} MB.`);
  if (hasPaper(row)) return problems;
  if (!canFollow) add('file', 'Choose a file.');
  else if (!follows) add('file', 'Choose a file, or tick "To follow".');
  else if (!due_on) add('due_on', 'Choose the day it is due.');
  // A day that has passed can stay as it is.
  else if (due_on < today && !saved.to_follow?.some((item) => item.title === title && item.due_on === due_on)) add('due_on', 'Choose today or a later day.');
  return problems;
}));

export const isTooBigTogether = (rows: PaperRow[]) => rows.reduce((total, { file }) => total + (file?.size ?? 0), 0) > TOTAL_LIMIT * MB;
export const TOO_BIG_TOGETHER = `These files are too big together. The limit is ${TOTAL_LIMIT} MB. Choose smaller files.`;

/** What the API wants, and which rows it is about: the API counts them. */
export const paperData = (rows: PaperRow[], saved: Papers) => {
  const files = rows.filter(hasPaper);
  const later = rows.filter((row) => !hasPaper(row) && row.follows);
  return {
    // An empty list gets lost when there are files, so "nothing to follow" is sent as null.
    fields: {
      ...documentData(files.map(({ key, title, old, file }) => ({ key, title: title.trim(), old: file ? undefined : old, file })), saved.documents),
      to_follow: later.length ? later.map(({ title, due_on }) => ({ title: title.trim(), due_on })) : null,
    },
    keys: { documents: files.map(({ key }) => key), to_follow: later.map(({ key }) => key) },
  };
};

/** "documents.0.file" of the API, as the problem of a row. */
export const paperErrors = (errors: Record<string, string[]>, keys: ReturnType<typeof paperData>['keys']) => Object.fromEntries(Object.entries(errors).map(([name, texts]) => {
  const [, list, index, part = ''] = /^(documents|to_follow)\.(\d+)(?:\.(\w+))?/.exec(name) ?? [];
  const key = list && keys[list as keyof typeof keys][Number(index)];
  if (!key) return [name, texts];
  const known = part === 'title' ? part : list === 'to_follow' ? 'due_on' : 'file';
  return [problemKey(key, known), texts];
}));

/** The problems of one row, by the part of it. */
export const problemsOfPaper = (errors: Record<string, string>, key: string) => ({
  title: errors[problemKey(key, 'title')] ?? '', file: errors[problemKey(key, 'file')] ?? '', due_on: errors[problemKey(key, 'due_on')] ?? '',
});
