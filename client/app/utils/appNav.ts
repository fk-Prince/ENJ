import type { Role } from '~/api/types';
import type { IconName } from '~/components/app/Icon.vue';

export interface NavTab {
  id: string;
  label: string;
  icon: IconName;
}

export interface NavItem {
  to: string;
  label: string;
  icon: IconName;
  /** Starts a new group in the menu. */
  starts?: boolean;
  /** Lists the person's courses beside the sidebar. */
  courses?: boolean;
  /** Sub-pages, opened with ?tab=id. The first one is the default. */
  tabs?: NavTab[];
}

const studentUserTabs: NavTab[] = [
  { id: 'friends', label: 'Friends', icon: 'users' },
  { id: 'teachers', label: 'My teachers', icon: 'teacher' },
  { id: 'parents', label: 'My parents', icon: 'heart' },
  { id: 'circle', label: 'My circle', icon: 'circle' },
];

const accountTabs: NavTab[] = [
  { id: 'all', label: 'Everyone', icon: 'circle' },
  { id: 'student', label: 'Students', icon: 'users' },
  { id: 'teacher', label: 'Teachers', icon: 'teacher' },
  { id: 'parent', label: 'Parents', icon: 'heart' },
  { id: 'school_registrar', label: 'Registrars', icon: 'clipboard' },
  { id: 'school_cashier', label: 'Cashiers', icon: 'card' },
  { id: 'school_admin', label: 'Local school administrators', icon: 'school' },
  { id: 'super_admin', label: 'Administrators', icon: 'lock' },
];

const resourceTabs: NavTab[] = [
  { id: 'locker', label: 'Locker', icon: 'lock' },
  { id: 'uploads', label: 'Uploaded files', icon: 'upload' },
  { id: 'school', label: 'School', icon: 'school' },
  { id: 'catalog', label: 'Catalog', icon: 'grid' },
];

/** Teachers see their classes and parents have no Users page, so neither has sub-pages. */
export const userTabsFor = (role?: Role) => {
  if (!isOfficeRole(role)) return role === 'student' ? studentUserTabs : undefined;
  const roles: string[] = rolesGivenBy(role);
  return accountTabs.filter((tab) => tab.id === 'all' || roles.includes(tab.id));
};

/** Only students hand in files. */
export const resourceTabsFor = (role?: Role) =>
  role === 'student' ? resourceTabs : resourceTabs.filter((tab) => tab.id !== 'uploads');

export const appNav: NavItem[] = [
  { to: '/home', label: 'Home', icon: 'home' },
  { to: '/courses', label: 'Courses', icon: 'book', courses: true },
  { to: '/assignments', label: 'Assignments', icon: 'clipboard' },
  { to: '/calendar', label: 'Calendar', icon: 'calendar' },
  { to: '/attendance', label: 'Attendance', icon: 'calendarCheck' },
  { to: '/groups', label: 'Groups', icon: 'users', starts: true },
  { to: '/users', label: 'Users', icon: 'user' },
  { to: '/resources', label: 'Resources', icon: 'folder' },
];

export const appHelp: NavItem = { to: '/help', label: 'Help', icon: 'help' };

const adminLink: NavItem = { to: '/admin', label: 'Admin', icon: 'briefcase', starts: true };
const paymentLink: NavItem = { to: '/admin/payments', label: 'Payments', icon: 'card', starts: true };
/** What isn't about learning: their grades, schedule, program and what they pay. */
const portalLink: NavItem = { to: '/portal/home', label: 'Student portal', icon: 'card', starts: true };
/** Registrars find their students in the admin area, and cashiers only need the payments. */
const HIDDEN: Partial<Record<Role, string[]>> = {
  school_registrar: ['/courses', '/assignments', '/calendar', '/attendance', '/users'],
  school_cashier: ['/courses', '/assignments', '/calendar', '/attendance', '/users', '/groups'],
  parent: ['/users'],
};

/** The whole menu of super admins. Pages without a file of their own get pages/admin/[page].vue. */
export const superNav: NavItem[] = [
  { to: '/admin', label: 'Dashboard', icon: 'grid' },
  { to: '/admin/schools', label: 'Schools', icon: 'school' },
  { to: '/admin/rooms', label: 'Rooms', icon: 'door' },
  { to: '/admin/affiliates', label: 'Affiliates', icon: 'link' },
  { to: '/admin/personnel', label: 'Personnel', icon: 'briefcase', starts: true },
  { to: '/admin/students', label: 'Students', icon: 'users' },
  { to: '/admin/programs', label: 'Programs', icon: 'book', starts: true },
  { to: '/admin/terms', label: 'Terms', icon: 'calendar' },
  { to: '/admin/classes', label: 'Classes', icon: 'teacher' },
  { to: '/admin/certificates', label: 'Certificates', icon: 'award' },
  { to: '/admin/announcements', label: 'Announcements', icon: 'megaphone', starts: true },
  { to: '/admin/activity-logs', label: 'Activity logs', icon: 'pulse' },
  { to: '/admin/reports', label: 'Reports', icon: 'chart' },
];

/** The menu for this kind of user, with the right sub-pages. */
export const navFor = (role?: Role): NavItem[] => role === 'super_admin' ? superNav : [
  ...appNav
    .filter((item) => !role || !HIDDEN[role]?.includes(item.to))
    .map((item) => {
      if (item.to === '/users') return { ...item, tabs: userTabsFor(role) };
      if (item.to === '/resources') return { ...item, tabs: resourceTabsFor(role) };
      return item;
    }),
  ...(role === 'student' ? [portalLink] : []),
  ...(isOfficeRole(role) ? [adminLink] : []),
  ...(role === 'school_cashier' ? [paymentLink] : []),
];

/** The menu of the student portal. */
export const portalNav: { label?: string; items: Pick<NavItem, 'to' | 'label' | 'icon'>[] }[] = [
  { items: [{ to: '/portal/home', label: 'Home', icon: 'home' }] },
  {
    label: 'Information',
    items: [
      { to: '/portal/grades', label: 'Grades', icon: 'star' },
      { to: '/portal/schedule', label: 'Class schedule', icon: 'clock' },
      { to: '/portal/curriculum', label: 'Program curriculum', icon: 'book' },
      { to: '/portal/balances', label: 'Balances', icon: 'wallet' },
    ],
  },
  {
    label: 'Others',
    items: [
      { to: '/portal/news', label: 'News', icon: 'megaphone' },
      { to: '/portal/about', label: 'About', icon: 'info' },
      { to: '/portal/faqs', label: 'FAQs', icon: 'help' },
    ],
  },
];

const adminNav: Pick<NavItem, 'to' | 'label'>[] = [
  { to: '/admin', label: 'Dashboard' },
  { to: '/admin/enrollment', label: 'Enrollment' },
  { to: '/admin/payments', label: 'Payments' },
  { to: '/admin/students', label: 'Students' },
  { to: '/admin/personnel', label: 'Personnel' },
  { to: '/admin/classes', label: 'Classes' },
  { to: '/admin/rooms', label: 'Rooms' },
  { to: '/admin/groups', label: 'Groups' },
  { to: '/admin/terms', label: 'Terms' },
  { to: '/admin/schools', label: 'Schools' },
];

/** The menu of the admin area. */
export const adminNavFor = (role?: Role) => adminNav.filter(({ to }) => {
  if (role === 'school_cashier') return to === '/admin/payments';
  if (to === '/admin/payments') return isAdminRole(role);
  if (to === '/admin/schools') return role === 'super_admin';
  return to !== '/admin/personnel' || isAdminRole(role);
});
