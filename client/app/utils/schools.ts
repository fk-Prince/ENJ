import type { School, SchoolDraft, SchoolLevel, SchoolStatus } from '~/api/types';

export const SCHOOL_STATUSES: { value: SchoolStatus; label: string }[] = [
  { value: 'active', label: 'Active' },
  { value: 'opening_soon', label: 'Opening soon' },
  { value: 'inactive', label: 'Inactive' },
];
export const SCHOOL_LEVELS: { value: SchoolLevel; label: string; detail?: string }[] = [
  { value: 'senior_high', label: 'Senior high school', detail: 'Grades 11 and 12' },
  { value: 'college', label: 'College' },
];
/** The usual papers of a school. Anything else is "Other", with a name. */
export const SCHOOL_DOCUMENTS = [
  'DepEd permit or recognition', 'CHED permit', 'TESDA registration', 'SEC registration', 'BIR registration', "Mayor's or business permit", 'Barangay clearance',
  'Occupancy permit', 'Fire safety certificate', 'Sanitary permit', 'Land title', 'Lease contract',
];

/** The fields of each step are the same as in SaveSchoolRequest on the server. */
export const SCHOOL_STEPS = [
  { id: 'basics', title: 'Basic info', fields: ['name', 'code', 'status', 'levels', 'uses_enj_logo', 'logo'] },
  { id: 'location', title: 'Location and contact', fields: ['province', 'city', 'barangay', 'street', 'zip_code', 'latitude', 'longitude', 'phone', 'email', 'head_uuid'] },
  { id: 'facilities', title: 'Facilities', fields: ['floors_count', 'floor_area', 'rooms_count', 'capacity', 'building', 'lease_ends_on'] },
  { id: 'legal', title: 'Legal and documents', fields: ['deped_school_id', 'permit_number', 'permit_expires_on', 'documents', 'removed_documents'] },
  { id: 'review', title: 'Review', fields: [] },
] as const;
export const REVIEW_STEP = SCHOOL_STEPS.length;

/** The first step with one of these errors, like "documents.0.title". */
export const stepOfErrors = (errors: Record<string, string>) => {
  const wrong = Object.keys(errors).map((key) => key.split('.')[0]);
  const index = SCHOOL_STEPS.findIndex(({ fields }) => fields.some((field) => wrong.includes(field)));
  return index < 0 ? undefined : index + 1;
};

const EMPTY = {
  name: '', code: '', status: 'active' as SchoolStatus, levels: [] as SchoolLevel[], uses_enj_logo: true,
  province: '', city: '', barangay: '', street: '', zip_code: '', latitude: null as number | null, longitude: null as number | null, phone: '', email: '',
  head_uuid: '', head_name: '',
  floors_count: '' as number | '', floor_area: '' as number | '', rooms_count: '' as number | '', capacity: '' as number | '', building: '' as 'owned' | 'leased' | '', lease_ends_on: '',
  deped_school_id: '', permit_number: '', permit_expires_on: '',
};
export type SchoolFormData = typeof EMPTY;

const NUMBERS = ['latitude', 'longitude', 'floors_count', 'floor_area', 'rooms_count', 'capacity'];

/** The fields of the form, from a school, a draft or nothing. */
export const schoolForm = (from?: School | SchoolDraft['form'] | null): SchoolFormData => {
  const known = { ...(from as Record<string, unknown> | null | undefined) };
  const head = (from as School | undefined)?.head;
  if (head) Object.assign(known, { head_uuid: head.uuid, head_name: head.name });
  return Object.fromEntries(Object.entries(EMPTY).map(([name, empty]) => {
    const value = known[name] ?? empty;
    // A draft that was sent with files has its numbers as text.
    return [name, NUMBERS.includes(name) && typeof value === 'string' && value !== '' && !Number.isNaN(Number(value)) ? Number(value) : Array.isArray(value) ? [...value] : value];
  })) as SchoolFormData;
};

/** What the API wants. Nothing chosen is sent too, otherwise the server wouldn't know it was cleared. */
export const schoolFields = ({ head_name: _, ...form }: SchoolFormData) => ({ ...form, levels: form.levels.length ? form.levels : null });

export const schoolPin = ({ latitude, longitude }: Pick<School, 'latitude' | 'longitude'>) => (latitude === null || longitude === null ? null : { lat: latitude, lng: longitude });

/** Opens at the summary, or at one of the steps. */
export const schoolPath = (uuid: string, step?: number) => `/admin/schools/${shortId(uuid)}${step ? `?step=${step}` : ''}`;
