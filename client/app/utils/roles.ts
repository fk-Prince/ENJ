import type { Role } from '~/api/types';

export const ROLES: { value: Role; label: string; detail?: string }[] = [
  { value: 'student', label: 'Student' },
  { value: 'teacher', label: 'Teacher' },
  { value: 'parent', label: 'Parent' },
  { value: 'school_registrar', label: 'School Registrar', detail: 'Enrolls students and keeps their accounts' },
  { value: 'school_cashier', label: 'School Cashier', detail: 'Receives the payments of enrollments' },
  { value: 'school_admin', label: 'Local School Administrator', detail: 'Runs courses, announcements and accounts' },
  { value: 'super_admin', label: 'Administrator', detail: 'Can do everything, also change other administrators' },
];

export const roleLabel = (role?: Role) => ROLES.find((item) => item.value === role)?.label ?? '';

/** School admins and super admins. */
export const isAdminRole = (role?: Role) => role === 'school_admin' || role === 'super_admin';
/** They look after enrollments and accounts in the admin area. */
export const isOfficeRole = (role?: Role) => role === 'school_registrar' || isAdminRole(role);
/** Everyone who may open the admin area. Cashiers only have the payments there. */
export const isDeskRole = (role?: Role) => role === 'school_cashier' || isOfficeRole(role);
export const isStaffRole = (role?: Role) => role === 'teacher' || isAdminRole(role);
/** Everyone who works at the school. They have an employee number. */
export const isEmployeeRole = (role?: Role) => role === 'teacher' || isDeskRole(role);

/** For now super admins have an empty Home and Dashboard. Return false to fill them again. */
export const hasPlainUi = (role?: Role) => role === 'super_admin';

/** Super admins and parents don't belong to a school. */
export const needsSchool = (role?: Role) => !!role && role !== 'super_admin' && role !== 'parent';
/** Registrars and cashiers have no courses, assignments or calendar. */
export const hasCourses = (role?: Role) => role !== 'school_registrar' && role !== 'school_cashier';

/** The kinds of accounts someone may add and change. The API checks this too. */
export const rolesGivenBy = (mine?: Role): Role[] => {
  if (mine === 'super_admin') return ROLES.map((role) => role.value);
  if (mine === 'school_admin') return ['student', 'teacher', 'parent'];
  return mine === 'school_registrar' ? ['student', 'parent'] : [];
};
export const canManageAccount = (mine: Role | undefined, role: Role) => rolesGivenBy(mine).includes(role);

/** The page someone starts on after logging in. */
export const homePath = (role?: Role) => {
  if (isAdminRole(role)) return '/admin';
  if (role === 'school_cashier') return '/admin/payments';
  return role === 'school_registrar' ? '/admin/enrollment' : '/home';
};
