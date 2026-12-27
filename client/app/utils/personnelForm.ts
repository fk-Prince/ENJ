import type { Certificate, Education, EmploymentType, Role, SchoolBrief, User } from '~/api/types';

/** The kinds of employees someone may add and change. */
export const personnelRolesFor = (mine?: Role) => ROLES.filter(({ value }) => isEmployeeRole(value) && canManageAccount(mine, value));

/** The fields of each step are the same as in SaveUserRequest on the server. */
export const PERSONNEL_STEPS = [
  { id: 'account', title: 'Account', fields: ['role', 'school_uuids', 'first_name', 'middle_name', 'last_name', 'suffix', 'email', 'login_id', 'birth_date', 'password', 'is_active', 'photo'] },
  { id: 'contact', title: 'Contact', fields: ['phone', 'current_address', 'same_address', 'permanent_address', 'emergency_name', 'emergency_relationship', 'emergency_phone'] },
  { id: 'work', title: 'Work', fields: ['hired_on', 'employment_type', 'program_uuids', 'position'] },
  { id: 'qualifications', title: 'Qualifications and documents', fields: ['education', 'specialization', 'certificates', 'documents', 'removed_documents'] },
  { id: 'review', title: 'Review', fields: [] },
] as const;
export const PERSONNEL_REVIEW_STEP = PERSONNEL_STEPS.length;

/** Only teachers are asked for qualifications. */
export const personnelSteps = (role: Role) => PERSONNEL_STEPS.map(({ id, title }) => ({ id, title: id === 'qualifications' && role !== 'teacher' ? 'Documents' : title }));

/** The first step with one of these errors, like "certificates.0.title". */
export const stepOfPersonnelErrors = (errors: Record<string, string>) => {
  const wrong = Object.keys(errors).map((key) => key.split('.')[0]);
  const index = PERSONNEL_STEPS.findIndex(({ fields }) => fields.some((field) => wrong.includes(field)));
  return index < 0 ? undefined : index + 1;
};

/** The error of a list, or the first one of something in it. */
export const listProblem = (errors: Record<string, string>, field: string) =>
  errors[field] ?? Object.entries(errors).find(([name]) => name.startsWith(`${field}.`))?.[1];

export interface CertificateRow {
  key: string;
  type: Certificate['type'] | '';
  title: string;
  number: string;
  expires_on: string;
}
export const certificateRows = (certificates: Certificate[] = []): CertificateRow[] =>
  certificates.map(({ type, title, number, expires_on }, index) => ({ key: `saved-${index}`, type, title, number, expires_on: expires_on ?? '' }));

/** The fields of the form, from someone or nothing. */
export const personnelForm = (person: User | undefined, role: Role) => ({
  role: person?.role ?? role,
  first_name: person?.first_name ?? '',
  middle_name: person?.middle_name ?? '',
  last_name: person?.last_name ?? '',
  suffix: person?.suffix ?? '',
  email: person?.email ?? '',
  login_id: person?.login_id ?? '',
  birth_date: person?.birth_date ?? '',
  password: '',
  is_active: person?.is_active ?? true,
  phone: person?.phone ?? '',
  current_address: addressForm(person?.current_address),
  same_address: !!person?.current_address && addressText(person.current_address) === addressText(person.permanent_address),
  permanent_address: addressForm(person?.permanent_address),
  emergency_name: person?.emergency_name ?? '',
  emergency_relationship: person?.emergency_relationship ?? '',
  emergency_phone: person?.emergency_phone ?? '',
  school_uuids: (person?.schools ?? []).map(({ uuid }) => uuid),
  hired_on: person?.hired_on ?? '',
  employment_type: (person?.employment_type ?? '') as EmploymentType | '',
  program_uuids: (person?.programs ?? []).map(({ uuid }) => uuid),
  position: person?.position ?? '',
  education: (person?.education ?? '') as Education | '',
  specialization: person?.specialization ?? '',
});
export type PersonnelFormData = ReturnType<typeof personnelForm>;

/** What the API wants for this kind of account, without the files. It refuses fields of another kind. */
export const personnelFields = (form: PersonnelFormData, certificates: CertificateRow[], person?: User): Record<string, unknown> => {
  const { is_active, password, current_address, permanent_address, school_uuids, employment_type, program_uuids, position, education, specialization, ...both } = form;
  // An empty list gets lost when there are files, so clearing one is sent as null.
  const list = (now: unknown[], before?: unknown[]) => (now.length ? now : before?.length ? null : undefined);
  // Without anything filled in there is no address.
  const orNone = (address: AddressFormData) => (addressText(address) ? address : null);
  return {
    ...both,
    current_address: orNone(current_address),
    ...(form.same_address ? {} : { permanent_address: orNone(permanent_address) }),
    ...(person ? { is_active } : {}),
    ...(password ? { password } : {}),
    ...(needsSchool(form.role) ? { school_uuids: school_uuids.length ? school_uuids : null } : {}),
    ...(form.role === 'teacher' ? {
      employment_type, education, specialization,
      program_uuids: list(program_uuids, person?.programs),
      certificates: list(certificates.map(({ key: _, expires_on, ...row }) => ({ ...row, expires_on: expires_on || null })), person?.certificates),
    } : { position }),
  };
};

/** What the virtual ID shows. */
export interface PersonnelCard {
  name: string;
  photo_url: string | null;
  role: Role;
  position: string | null;
  employee_number: string | null;
  schools: SchoolBrief[];
}
