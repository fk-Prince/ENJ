/** A course in the form of a new program. With a uuid it is one that exists already. */
export interface ProgramCourseItem {
  key: string;
  uuid?: string;
  code: string;
  title: string;
  units: number | string | null;
}
