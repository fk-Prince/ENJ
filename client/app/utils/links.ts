import type { CourseDetails } from '~/api/types';

/** Links show only the last part of an id. The API finds the course or person with that too. */
export const shortId = (uuid = '') => uuid.slice(-12);
export const isSameId = (uuid: string | undefined, id: string) => !!id && shortId(uuid) === shortId(id);

export const programPath = (uuid?: string, page = '') => `/admin/programs/${shortId(uuid)}${page && `/${page}`}`;

export const userPath = (uuid?: string) => `/users/${shortId(uuid)}`;

const courseUrl = (uuid: string | undefined, query: Record<string, string | undefined>) => {
  const text = new URLSearchParams(Object.entries(query).flatMap(([name, value]) => (value ? [[name, value]] : []))).toString();
  return `/courses/${shortId(uuid)}${text ? `?${text}` : ''}`;
};

/** With an activity, handout or text of the course, the link opens that. With a class, it shows that class. */
export const coursePath = (uuid?: string, item?: string, inClass?: string) => courseUrl(uuid, { open: shortId(item), class: shortId(inClass) });

/** For links on the page of a course: teachers and admins stay in the class they look at. */
export const courseLink = (course: CourseDetails, item?: string) => courseUrl(course.uuid, { open: shortId(item), ...course.kept });
