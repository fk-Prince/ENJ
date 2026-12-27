/** A class of a list, or one to choose in an enrollment. There `taken` also has the enrollments on their way. */
interface Sized {
  max_students?: number | null;
  students_count?: number;
  taken?: number;
}
const takenIn = ({ taken, students_count }: Sized) => taken ?? students_count ?? 0;

/** Null: the class has no maximum. */
export const placesLeft = (item: Sized) => (item.max_students ? Math.max(item.max_students - takenIn(item), 0) : null);
export const isClassFull = (item: Sized) => placesLeft(item) === 0;
/** All classes of a course together: only then nobody can be added anymore. */
export const isCourseFull = (classes: Sized[]) => classes.length > 0 && classes.every(({ max_students }) => max_students)
  && classes.reduce((left, item) => left + item.max_students! - takenIn(item), 0) <= 0;

/** "28 of 30 students", or "28 students" without a maximum. */
export const classSize = (item: Sized) => (item.max_students
  ? `${takenIn(item)} of ${counted(item.max_students, 'student', 'students')}`
  : counted(takenIn(item), 'student', 'students'));
/** "2 places left" */
export const placesText = (places: number) => `${counted(places, 'place', 'places')} left`;

/** "Class 1B still has 4 places." */
const stillHas = (name: string, places: number | null) => `${name} still has ${places === null ? 'places' : counted(places, 'place', 'places')}.`;
/** For someone who chooses a full class, or section, while another one has places. Otherwise empty. */
export const otherPlaces = <T extends { code: string }>(kind: 'Class' | 'Section', item: T, others: T[], places: (one: T) => number | null) => {
  if (places(item) !== 0) return '';
  const other = others.find((one) => one.code !== item.code && places(one) !== 0);
  return other ? `${kind} ${item.code} is full. ${stillHas(`${kind} ${other.code}`, places(other))}` : '';
};

/** The classes of each course stay together, with the full ones after the ones that have places. */
export const fullClassesLast = <T extends Sized & { course: { uuid: string } }>(classes: T[]) => {
  const groups = new Map<string, T[]>();
  for (const item of classes) groups.set(item.course.uuid, [...(groups.get(item.course.uuid) ?? []), item]);
  return [...groups.values()].flatMap((group) => [...group.filter((item) => !isClassFull(item)), ...group.filter(isClassFull)]);
};
