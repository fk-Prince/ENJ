import type { Education, EmploymentType, User } from '~/api/types';

/** Everyone who works at ENJ: teachers, registrars, cashiers and admins. */
export const PERSONNEL_ROLES = ['teacher', 'school_registrar', 'school_cashier', 'school_admin', 'super_admin'] as const;

export const EMPLOYMENT_TYPES: { value: EmploymentType; label: string }[] = [
  { value: 'full_time', label: 'Full time' },
  { value: 'part_time', label: 'Part time' },
  { value: 'contractual', label: 'Contractual' },
];

export const EDUCATIONS: { value: Education; label: string }[] = [
  { value: 'high_school', label: 'High school' },
  { value: 'vocational', label: 'Vocational or technical course' },
  { value: 'bachelor', label: "Bachelor's degree" },
  { value: 'master', label: "Master's degree" },
  { value: 'doctorate', label: 'Doctorate' },
];

/** The types to choose from. "Other" is added by AppDocuments. */
export const PERSONNEL_DOCUMENTS = ['Resume', 'Valid ID', 'Diploma', 'Transcript of records', 'PRC license', 'NTTC', 'National certificate', 'Contract', 'NBI clearance', 'Medical certificate'];

/** The page of one employee, in the admin area. */
export const personnelPath = (uuid?: string, page = '') => `/admin/personnel/${shortId(uuid)}${page && `/${page}`}`;

/** What is on their ID: the job title, or else the kind of account. */
export const jobTitle = (person: Pick<User, 'position' | 'role'>) => person.position || roleLabel(person.role);

/** "ENJ - Davao City", "3 schools" or "All schools". */
export const branchesLabel = (person: Pick<User, 'role' | 'schools'>) => {
  if (person.role === 'super_admin') return 'All schools';
  const schools = person.schools ?? [];
  return schools.length > 1 ? `${schools.length} schools` : schools[0]?.name ?? '';
};
