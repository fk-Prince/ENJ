// What the Laravel API sends. The matching files are in server/app/Http/Resources.
export type Role = 'super_admin' | 'school_admin' | 'school_registrar' | 'school_cashier' | 'teacher' | 'student' | 'parent';

/** Where personel, students, classes and groups belong. */
export interface Address {
  province: string | null;
  city: string | null;
  barangay: string | null;
  street: string | null;
  zip_code: string | null;
}

export interface SchoolBrief {
  uuid: string;
  name: string;
  /** Short name, for lists. */
  code: string;
}

/** A paper of a school or of someone who works there. The file is in Cloudflare. */
export interface TitledDocument {
  id: string;
  title: string;
  /** Of the file. */
  name: string;
  size_bytes: number;
  /** Of papers of a school, like 2027-06-30. */
  expires_on?: string | null;
}

export type SchoolStatus = 'active' | 'opening_soon' | 'inactive';
export type SchoolLevel = 'senior_high' | 'college';

export interface School extends SchoolBrief {
  status: SchoolStatus;
  levels: SchoolLevel[];
  /** Null for schools from before this was asked. */
  province: string | null;
  city: string | null;
  barangay: string | null;
  street: string | null;
  zip_code: string | null;
  /** The pin on the map. */
  latitude: number | null;
  longitude: number | null;
  floors_count: number | null;
  /** In square meters. */
  floor_area: number | null;
  rooms_count: number | null;
  /** How many students fit in at the same time. */
  capacity: number | null;
  phone: string | null;
  email: string | null;
  /** Their own logo. */
  logo_url: string | null;
  uses_enj_logo: boolean;
  /** From here to the documents only for super admins. */
  head?: { uuid: string; name: string } | null;
  building?: 'owned' | 'leased' | null;
  lease_ends_on?: string | null;
  deped_school_id?: string | null;
  permit_number?: string | null;
  permit_expires_on?: string | null;
  documents?: TitledDocument[];
  personels_count: number;
  students_count: number;
  classes_count: number;
}

/** A school that isn't finished yet. */
export interface SchoolDraft {
  uuid: string;
  step: number;
  /** What was filled in, right or wrong. */
  form: Record<string, unknown>;
  logo_url: string | null;
  documents: TitledDocument[];
  updated_at: string;
}

/** Something the institute offers, like Cookery NC II. It doesn't belong to a school or a term. */
export interface Program {
  uuid: string;
  name: string;
  code: string;
  level: NonNullable<User['level']>;
  /** How long it takes. */
  years: number;
  /** The most a student can take in one term. */
  max_units: number;
  /** The part of the tuition to pay before someone is enrolled. Null: any amount. 0: nothing. */
  enrollment_fee: number | null;
  /** Also a part of the tuition. */
  miscellaneous_fee: number | null;
  /** The whole tuition of one semester, one school year or until the end, with both fees in it. Only `exam` is without them: one exam or quarter. Null: not offered. */
  prices: Record<PricePlan, number | null>;
  /** How many exams or quarters a semester has. Null without a price for them. */
  exams_per_term: number | null;
  description: string | null;
  is_active: boolean;
  courses_count?: number;
  /** Only on the page of the program. */
  courses?: Course[];
}

export interface TermBrief {
  uuid: string;
  name: string;
  /** Closed: its classes are kept to look at, but nobody enrolls or hands in anymore. */
  is_open: boolean;
}

/** A school year or semester. Dates are like 2026-06-01. */
export interface Term extends TermBrief {
  starts_on: string;
  ends_on: string;
  classes_count: number;
}

export interface User {
  uuid: string;
  role: Role;
  name: string;
  first_name: string;
  middle_name: string | null;
  last_name: string;
  suffix: string | null;
  initials: string;
  /** Short line under the name, like "Grade 12" or "Admin". */
  detail: string;
  email: string;
  photo_url: string | null;
  is_active: boolean;
  about: string | null;
  /** Only for the logged-in person. */
  settings?: Settings;
  /** Only for the logged-in person: they still have the automatic first password. */
  must_change_password?: boolean;
  student_number?: string;
  level?: 'senior_high' | 'college' | 'tech_voc';
  year_level?: number | null;
  employee_number?: string;
  login_id?: string | null;
  /** The job title of personnel. */
  position?: string | null;
  /** The school of a student. Of personnel it is the first one. Null for super admins, who belong to every school, and for parents. */
  school?: SchoolBrief | null;
  /** The branches of personnel. Empty for super admins. */
  schools?: SchoolBrief[];
  /** The rest is of personnel, and only for admins. */
  /** False until they chose a password with their link. */
  has_password?: boolean;
  /** Not for super admins who log in with Microsoft. */
  uses_password?: boolean;
  /** Whether you may change their email, User ID and password, and turn the account off. */
  can_change_login?: boolean;
  birth_date?: string | null;
  phone?: string | null;
  current_address?: Address | null;
  permanent_address?: Address | null;
  emergency_name?: string | null;
  emergency_relationship?: string | null;
  emergency_phone?: string | null;
  employment_type?: EmploymentType | null;
  hired_on?: string | null;
  education?: Education | null;
  specialization?: string | null;
  certificates?: Certificate[];
  programs?: { uuid: string; name: string; code: string }[];
  documents?: TitledDocument[];
}

export type EmploymentType = 'full_time' | 'part_time' | 'contractual';
export type Education = 'high_school' | 'vocational' | 'bachelor' | 'master' | 'doctorate';

/** A TESDA certificate of a teacher: NTTC (trainer) or NC (national certificate). */
export interface Certificate {
  type: 'NTTC' | 'NC';
  /** The qualification, like Cookery NC II. */
  title: string;
  number: string;
  expires_on: string | null;
}

/** With it, someone chooses their password once. Only shown right after it was made. */
export interface PasswordLink {
  url: string;
  expires_at: string;
  /** Whether it was also sent to their school email. */
  emailed: boolean;
}

/** Of a new student. The password is the first one, and only shown right after the account was made. */
export interface MicrosoftAccount {
  email: string;
  password: string;
}

/** Defaults are in server/app/Support/Settings.php. */
export interface Settings {
  display: { auto_slide: boolean; notification_sound: boolean };
  social: Record<SocialSite, string | null>;
  privacy: { friend_requests: boolean; messages: boolean; listed: boolean; show_portfolio: boolean; show_photos: boolean };
}

export type SocialSite = 'facebook' | 'instagram' | 'x' | 'linkedin';

export interface CourseBrief {
  uuid: string;
  title: string;
  cover_url: string | null;
}

export interface Course extends CourseBrief {
  code: string;
  units: number;
  /** Courses someone has to pass first. Only for admins. */
  prerequisites?: { uuid: string; code: string; title: string }[];
  is_active: boolean;
  description: string | null;
  /** What it is part of. Only for admins. */
  programs?: { uuid: string; name: string; code: string }[];
  /** The ones this person sees: students get their own class. */
  classes: CourseClass[];
  /** For students. */
  lessons_total?: number;
  lessons_done?: number;
  is_completed?: boolean;
  next_lesson?: { uuid: string; title: string } | null;
  next_activity?: { uuid: string; title: string; due_at: string } | null;
}

/** One class of a course, with its own teacher, students and due dates. The modules are the same for every class. */
export interface CourseClass {
  uuid: string;
  /** The class code: the year and a letter, like 4A. The server makes it, and it is only unique in its course, term and school. */
  code: string;
  /** Null until an admin chooses one. */
  teacher: { uuid: string; name: string } | null;
  term: TermBrief;
  /** Not for students and parents. */
  school?: SchoolBrief;
  /** For students, on the page of a course: whether they can finish sections and submit work. Not in a closed term or an older class. */
  can_work?: boolean;
  /** When it meets each week. */
  schedules?: ClassSchedule[];
  /** Null: no maximum. A full class can still get students while another class of the course has places. */
  max_students?: number | null;
  students_count?: number;
  /** For its teacher and admins, in percent. Null without students or given sections. */
  progress?: number | null;
}

/** In the list of classes in the admin area. */
export interface ClassRow extends CourseClass {
  course: CourseBrief & { code: string; units: number };
  students_count: number;
}

/** A student on the Enrollment page, with their classes in the chosen term. */
export interface EnrollStudent {
  uuid: string;
  name: string;
  initials: string;
  photo_url: string | null;
  detail: string;
  student_number: string;
  school: SchoolBrief;
  classes: { uuid: string; code: string; course: { uuid: string; title: string; code: string } }[];
}

/** What a list of students does, or did when `saved` is true. */
export interface ImportResult {
  saved: boolean;
  rows: number;
  /** Students who get an account. */
  added: number;
  /** Students who have an account already. They are only added to the group. */
  existing: number;
  new_groups: string[];
  /** Nothing is saved while there are any. `line` is the line in the file. */
  errors: { line: number; message: string }[];
}

/** For the first page of the admin area. Of the person's own school, or all for super admins. */
export interface AdminSummary {
  /** The newest open term. Null: add one first. */
  term: Term | null;
  schools_count: number;
  courses_count: number;
  students_count: number;
  classes_count: number;
  /** In that term. */
  students_without_class: number;
  classes_without_teacher: number;
}

/** The numbers on Home, for the newest open term. A percentage is null when there is nothing to count yet. */
export interface AdminKpis {
  term: Term | null;
  students_count: number;
  enrolled_count: number;
  due_count: number;
  on_time_count: number;
  on_time_percent: number | null;
  graded_count: number;
  average_score: number | null;
  waiting_count: number;
}

export type ActivityType = 'handout' | 'text' | 'activity' | 'laboratory' | 'task' | 'matching' | 'multiple_choice';

export interface ActivityFile {
  uuid: string;
  name: string;
  mime_type: string;
  size_bytes: number;
}

export interface QuizQuestion {
  uuid: string;
  question: string;
  /** Multiple choice, in order: A, B, C and so on. */
  choices?: string[];
  /** The right answer, only for teachers and admins: its text in a matching quiz, or which choice it is, from 0. */
  answer?: string;
  right?: number;
}

/** What a student answered to one question. */
export interface QuizResult {
  question_uuid: string;
  /** Null when they left it empty. */
  answer: string | null;
  is_correct: boolean;
  right_answer: string;
}

export interface Quiz {
  questions: QuizQuestion[];
  /** For students in a matching quiz: all answers in the box, also wrong ones. */
  answers?: string[];
  /** For teachers and admins in a matching quiz. */
  extra_answers?: string[];
  /** For teachers and admins: someone submitted it, so the questions can't change anymore. */
  is_answered?: boolean;
  /** For students, once they submitted it. */
  result?: QuizResult[];
  /** How many questions it has. A student gets the questions of a quiz with a time limit only once they start it. */
  questions_count: number;
  /** For students, only with a time limit: null until they start, and once it is submitted. */
  attempt?: QuizAttempt | null;
}

/** A quiz with a time limit that a student is answering now. */
export interface QuizAttempt {
  ends_at: string;
  /** Counted by the server, because the clock of a computer can be wrong. */
  seconds_left: number;
  /** What was saved so far, by the uuid of the question: which choice it is, from 0, or the text of the answer in a matching quiz. */
  answers: Record<string, string | number>;
}

/** Work that was submitted before the newest one. */
export interface EarlierSubmission {
  /** From 1. */
  number: number;
  submitted_at: string;
  score: number | null;
  feedback: string | null;
  graded_at: string | null;
  file: { uuid: string; name: string };
}

/** A section of a module. When it is given and due is up to each class, the rest is the same for the whole course. */
export interface Activity {
  uuid: string;
  type: ActivityType;
  title: string;
  instructions: string | null;
  max_score: number | null;
  /** How often a student can submit work: 1 for everything but activities, laboratory exercises and task performances. */
  max_submissions: number;
  /** Of a quiz, in minutes. Null: no limit. */
  time_limit: number | null;
  /** Only with a highest score, and null while this class has no due date for it. */
  due_at: string | null;
  allow_late: boolean;
  /** When the class got it. Null: its students don't see it yet. */
  given_at: string | null;
  position: number;
  /** Only in the details of a course. */
  lesson_uuid?: string;
  file?: ActivityFile | null;
  /** Only for a quiz, in the details of a course. */
  quiz?: Quiz;
  /** For students: they looked at it, finished or not. */
  is_opened?: boolean;
  /** For the teacher and admins: how the class did. */
  submissions_count?: number;
  graded_count?: number;
  score_avg?: number | null;
  /** For a teacher, in the list of what is not graded yet: how many students wait, and since when. */
  waiting_count?: number;
  waiting_since?: string;
  /** For students: a text or handout they finished. */
  is_finished?: boolean;
  /** For teachers and admins: change or remove the section itself, not only for one class. */
  can_edit?: boolean;
  course?: CourseBrief;
  /** In lists of what is due. Teachers and admins get a row for each class. */
  class?: { uuid: string; code: string };
  /** For students: what they submitted themselves. The newest one, which is the one that counts. */
  submission?: Submission | null;
  /** For students: a file they saved to submit later. Nothing else can be submitted until it is submitted or removed. */
  draft?: { file: { uuid: string; name: string }; saved_at: string } | null;
}

/** In lists of what is due. */
export type DueActivity = Activity & { due_at: string };

export interface Submission {
  uuid: string;
  submitted_at: string;
  score: number | null;
  feedback: string | null;
  graded_at: string | null;
  /** Null for a quiz, which has a result instead. */
  file: { uuid: string; name: string } | null;
  quiz_result?: QuizResult[];
  /** From 1: which submission of the student this is. */
  number: number;
  /** The newest first. */
  earlier: EarlierSubmission[];
  student?: { uuid: string; name: string };
}

/** Shown to people as a module. */
export interface Lesson {
  uuid: string;
  title: string;
  cover_url: string | null;
  position: number;
}

export interface CourseDetails extends Course {
  /** For students. */
  enrolled_at: string | null;
  /** The class that is shown. Null for only the content that all classes share. */
  class: CourseClass | null;
  /** Not from the API: what links on the page keep in the address, see courseLink. */
  kept?: { class?: string; tab?: string };
  lessons: Lesson[];
  activities: Activity[];
}

/** Someone opened the modules, or with an activity: that section. It doesn't say who. */
export interface CourseView {
  activity: { uuid: string; title: string; lesson_uuid: string } | null;
  viewed_at: string;
}

export interface Announcement {
  uuid: string;
  title: string;
  body: string;
  published_at: string;
}

export interface Notification {
  uuid: string;
  text: string;
  /** Who did it. */
  person: Person | null;
  read_at: string | null;
  created_at: string;
}

export interface Todo {
  uuid: string;
  text: string;
  done: boolean;
}

export interface Person {
  uuid: string;
  name: string;
  initials: string;
  detail: string;
  photo_url: string | null;
  email?: string;
  is_active?: boolean;
  /** Courses shared with the student, or taught to them. */
  courses?: CourseBrief[];
}

export interface Friendship {
  uuid: string;
  person: Person;
}

export interface StoredFile {
  uuid: string;
  name: string;
  size_bytes: number;
  added_at: string;
  in_locker?: boolean;
  /** Shared files only: whether this person may rename or remove it. */
  can_edit?: boolean;
  course: CourseBrief | null;
}

export interface Group {
  uuid: string;
  name: string;
  description: string | null;
  is_active: boolean;
  members_count: number;
  members?: Person[];
  /** Null: for all schools. */
  school: SchoolBrief | null;
  /** For admins and registrars. */
  can_edit?: boolean;
}

export interface Award {
  uuid: string;
  title: string;
  description: string | null;
  student: { uuid: string; name: string };
  course: CourseBrief | null;
  created_at: string;
}

export interface Mastery {
  course: CourseBrief;
  /** Average score, 0 to 100. */
  percent: number;
  graded_count: number;
}

export interface ProfileCourse extends CourseBrief {
  code: string;
  classes: CourseClass[];
  lessons_total?: number;
  lessons_done?: number;
  is_completed?: boolean;
}

/** The page of one person. The optional parts are only there when `can_view_all` is true. */
export interface Profile {
  uuid: string;
  name: string;
  first_name: string;
  initials: string;
  photo_url: string | null;
  role: Role;
  detail: string;
  about: string | null;
  is_online: boolean;
  social: Partial<Record<SocialSite, string>>;
  can_view_all: boolean;
  /** Whether the viewer may change this account. */
  can_manage: boolean;
  school?: SchoolBrief | null;
  /** The branches of staff. */
  schools?: SchoolBrief[];
  can_view_photos: boolean;
  can_view_portfolio: boolean;
  can_view_friends: boolean;
  courses: ProfileCourse[];
  groups: Group[];
  email?: string;
  is_active?: boolean;
  joined_at?: string;
  last_login_at?: string | null;
  student_number?: string | null;
  awards?: Award[];
  parents?: Person[];
  children?: Person[];
}

/** In a message or comment. A "file" can only be downloaded, the others are shown or played. */
export interface MessageFile {
  uuid: string;
  name: string;
  kind: 'image' | 'audio' | 'video' | 'file';
  url: string;
  size_bytes: number;
}

/** On a section with a highest score, between one student and whoever grades them. */
export interface ActivityComment {
  uuid: string;
  /** Null when there are only files. */
  body: string | null;
  author: Person;
  is_mine: boolean;
  /** Their own, while they can still write there. */
  can_change: boolean;
  is_edited: boolean;
  created_at: string;
  files: MessageFile[];
}

export interface Message {
  uuid: string;
  subject: string;
  body: string;
  files: MessageFile[];
  is_mine: boolean;
  /** The other person in it. */
  person: Person;
  read_at: string | null;
  created_at: string;
}

export interface Photo {
  uuid: string;
  url: string;
  caption: string | null;
  created_at: string;
}

export interface PortfolioItem {
  uuid: string;
  note: string | null;
  file: StoredFile;
  created_at: string;
}

/** One time a class meets each week. */
export interface ClassSchedule {
  /** 1 is Monday, 6 is Saturday. */
  day: number;
  /** School time, like "08:00". */
  starts_at: string;
  /** The server makes it: the units of the course in hours, shared over its times in the week. */
  ends_at: string;
  /** Its name. */
  room: string | null;
  room_uuid: string | null;
}

/** When a class uses a room. */
export interface RoomTime {
  day: number;
  starts_at: string;
  ends_at: string;
  class: { uuid: string; code: string };
  course: { uuid: string; code: string; title: string };
  teacher: string | null;
}

/** A room of a school, with its chairs on a grid. */
export interface Room {
  uuid: string;
  name: string;
  floor: number | null;
  /** From the front to the back, and from left to right. */
  rows_count: number;
  columns_count: number;
  /** Their places, like "2-5": the second row from the front, the fifth from the left. In that order. */
  chairs: string[];
  is_active: boolean;
  school: SchoolBrief;
  /** In the chosen term, and in terms at the same time. */
  times: RoomTime[];
}

/** Which chair each student of a class has. */
export interface ClassSeats {
  can_assign: boolean;
  students: { uuid: string; name: string; student_number: string | null }[];
  /** The rooms the class uses. */
  rooms: (Pick<Room, 'uuid' | 'name' | 'floor' | 'rows_count' | 'columns_count' | 'chairs'> & { seats: { chair: string; student_uuid: string }[] })[];
}

/** Approved: the cashier can receive the enrollment fee. Paid: it is reached, and the registrar can enroll them. The tuition can be paid later. */
export type EnrollmentStatus = 'draft' | 'pending' | 'returned' | 'approved' | 'paid' | 'enrolled';
export type StudentType = 'new' | 'old' | 'returnee' | 'transferee';
export type AcademicStatus = 'regular' | 'irregular';

/** What an enrollment says about the student. */
export interface EnrollmentInfo {
  first_name: string;
  middle_name: string | null;
  last_name: string;
  suffix: string | null;
  birth_date: string | null;
  sex: 'male' | 'female' | null;
  address: { province: string; city: string; barangay: string; street: string | null; zip_code: string | null } | null;
  phone: string | null;
  /** Their own. The school email is only asked when they are enrolled. */
  email: string | null;
  lrn: string | null;
  guardian_name: string | null;
  guardian_relationship: string | null;
  guardian_phone: string | null;
}

/** A class that can be chosen for a student. */
export interface EnrollmentClass {
  uuid: string;
  code: string;
  course: { uuid: string; code: string; title: string; units: number; prerequisites: { uuid: string; code: string; title: string }[] };
  teacher: string | null;
  schedules: ClassSchedule[];
  /** Students and enrollments on their way. */
  taken: number;
  max_students: number | null;
  is_full: boolean;
}

/** Another class of a course that a student is in, to go to. */
export interface OtherClass extends EnrollmentClass {
  /** Why it can't be chosen: it is at the same time as another class of the student. */
  overlaps: string | null;
}

/** Why a choice of subjects isn't fine. The registrar can allow it with a reason. */
export interface SubjectProblem {
  kind: 'prerequisite' | 'schedule' | 'units' | 'passed';
  text: string;
  /** The classes it is about. */
  class_uuids: string[];
}

export interface CreditedSubject {
  /** The course here that it counts as. */
  course: { uuid: string; code: string; title: string };
  /** What it was called at the other school. */
  title: string;
  grade: string;
  units: number;
}

/** One student in one term. */
export interface TermEnrollment {
  uuid: string;
  status: EnrollmentStatus;
  /** Whether it can still be filled in: a draft, or returned. */
  can_change: boolean;
  /** The furthest step that is saved, from 1. */
  step: number;
  student_type: StudentType;
  year_level: number | null;
  /** From what was filled in, or their record. Empty in a draft without a name. */
  name: string;
  term: { uuid: string; name: string; is_open: boolean };
  school: { uuid: string; name: string; code: string };
  program: { uuid: string; name: string; code: string; level: Program['level']; years: number; max_units: number };
  /** Null for someone new, until they are enrolled. */
  student: { uuid: string; name: string; student_number: string; email: string; /** Their Microsoft account couldn't be made yet. */ awaits_microsoft: boolean } | null;
  academic_status: AcademicStatus | null;
  section: string | null;
  /** How many documents still have to follow, and the first day one is due. */
  to_follow_count: number;
  to_follow_due: string | null;
  submitted_at: string | null;
  approved_at: string | null;
  paid_at: string | null;
  enrolled_at: string | null;
  updated_at: string;
  /** Only with one enrollment, not in the list. */
  info?: EnrollmentInfo | null;
  /** Whether enrolling makes a school email and Microsoft account too. */
  makes_microsoft?: boolean;
  previous_school?: { name: string; level: string; school_year: string | null } | null;
  credits?: CreditedSubject[];
  classes?: EnrollmentClass[];
  problems?: SubjectProblem[];
  override_reason?: string | null;
  documents?: TitledDocument[];
  to_follow?: { title: string; due_on: string }[];
  /** What this kind of student has to bring. */
  required_documents?: string[];
  /** The part of the tuition to pay before they are enrolled, fixed when it was approved. Null: any amount. 0: nothing. */
  enrollment_fee?: number | null;
  /** Also a part of the tuition, fixed at the same time. */
  miscellaneous_fee?: number | null;
  /** Null until it is chosen. */
  price_plan?: PricePlan | null;
  /** The whole tuition with that plan, with both fees in it. For exams it has all of them, and `exams` says how many. */
  price?: number | null;
  exams?: number | null;
  /** The tuition without what is paid. Null while no plan is chosen. */
  left?: number | null;
  paid?: number;
  /** An earlier enrollment that paid the whole program or this school year too. */
  covered_by?: { uuid: string; term: string } | null;
  payments?: Payment[];
  return_note?: string | null;
  created_by?: string | null;
  approved_by?: string | null;
  enrolled_by?: string | null;
}

/** What is on the registration and assessment form of a student. */
export interface PrintedEnrollment extends
  Pick<TermEnrollment, 'uuid' | 'status' | 'name' | 'student_type' | 'year_level' | 'academic_status' | 'section' | 'enrollment_fee' | 'miscellaneous_fee' | 'price_plan' | 'price' | 'exams' | 'left' | 'paid' | 'covered_by' | 'payments'> {
  student: { student_number: string; email: string } | null;
  term: { name: string };
  program: Pick<Program, 'name' | 'level'>;
  info?: Partial<EnrollmentInfo> | null;
  classes?: (Pick<EnrollmentClass, 'uuid' | 'code' | 'teacher' | 'schedules'> & { course: Omit<EnrollmentClass['course'], 'prerequisites'> })[];
}
/** A class with every period of its term. The grade is null until the teacher enters it. */
export type OwnClass = NonNullable<PrintedEnrollment['classes']>[number] & {
  teacher_photo: Pick<Person, 'initials' | 'photo_url'> | null;
  grades: { period: GradePeriod; label: string; grade: number | null; graded_at: string | null }[];
};
export type GradePeriod = 'prelim' | 'midterm' | 'pre_final' | 'final' | 'quarter_1' | 'quarter_2';

/** The grades of a class, for its teacher. Only what is entered is in `grades`. */
export interface ClassGrades {
  periods: { value: GradePeriod; label: string }[];
  students: (Pick<Person, 'uuid' | 'name' | 'initials' | 'photo_url'> & { student_number: string; grades: Partial<Record<GradePeriod, number>> })[];
}

export type CourseStatus = 'taken' | 'in_progress' | 'failed' | 'not_taken';
/** The program a student is in now, with how far they are. Null without an enrollment. */
export interface Curriculum {
  program: Pick<Program, 'name' | 'code' | 'level' | 'years'> | null;
  units: { required: number; taken: number; needed: number } | null;
  courses: { uuid: string; code: string; title: string; units: number; prerequisites: string[]; status: CourseStatus }[];
}

/** As a student gets their own. */
export interface OwnEnrollment extends PrintedEnrollment {
  classes: OwnClass[];
  school: PrintedSchool;
  term: { name: string; starts_on: string; ends_on: string };
}
/** On top of what is printed. */
export type PrintedSchool = Pick<School, 'name' | 'province' | 'city' | 'barangay' | 'street' | 'zip_code' | 'phone' | 'email'>;

/** How the tuition is paid: for each exam or quarter of a semester, one semester, one school year or the whole program. */
export type PricePlan = 'exam' | 'term' | 'year' | 'whole';

export type PaymentMethod = 'cash' | 'e_wallet' | 'bank_transfer' | 'check';

/** It is never changed or deleted. A mistake is voided, and then it doesn't count. */
export interface Payment {
  uuid: string;
  /** What it is for. */
  description: string;
  method: PaymentMethod;
  reference: string | null;
  receipt_number: string;
  amount: number;
  paid_on: string;
  received_by: string | null;
  void_reason: string | null;
  voided_at: string | null;
  voided_by: string | null;
}

/** A payment for something else, like a uniform. It belongs to a student and counts for no enrollment. */
export interface OtherPayment extends Payment {
  student: { uuid: string; name: string; student_number: string };
  school: SchoolBrief;
}

/** An enrollment as the cashier sees it. `prices` and `exams_per_term` are what the program asks now. */
export interface EnrollmentPayment extends
  Pick<TermEnrollment, 'uuid' | 'status' | 'name' | 'student_type' | 'year_level' | 'approved_at' | 'paid_at'>,
  Required<Pick<TermEnrollment, 'enrollment_fee' | 'miscellaneous_fee' | 'price_plan' | 'price' | 'exams' | 'left' | 'paid' | 'covered_by'>>,
  Pick<Program, 'prices' | 'exams_per_term'> {
  can_pay: boolean;
  can_void: boolean;
  can_change_plan: boolean;
  student_number: string | null;
  term: { uuid: string; name: string };
  school: { uuid: string; name: string; code: string };
  program: { uuid: string; name: string; code: string; level: Program['level'] };
  /** Only with one enrollment, not in the list. */
  payments?: Payment[];
}

/** Step 4 of an enrollment. */
export interface EnrollmentSubjects {
  /** Whole sections of the program in this year, like 1A. */
  sections: { code: string; units: number; class_uuids: string[]; is_full: boolean; /** The fewest that are left in one of its classes. Null: no maximum. */ places: number | null }[];
  /** Every class that can be chosen: courses of the program, at this school in this term. */
  classes: EnrollmentClass[];
  /** Every active course of the program, also without a class this term. */
  courses: { uuid: string; code: string; title: string; units: number; /** Every class of it is full, so nobody can be added. */ is_full: boolean }[];
  max_units: number;
  suggestion: { status: AcademicStatus; reasons: string[] };
  /** What they took here in other terms. Null: nobody recorded how it ended. */
  earlier: { course: { uuid: string; code: string; title: string }; term: { uuid: string; name: string }; result: 'passed' | 'failed' | null }[];
}

/** Someone who was a student here before. */
export interface StudentRecord {
  uuid: string;
  name: string;
  student_number: string;
  level: Program['level'];
  year_level: number | null;
  school: { uuid: string; name: string; code: string };
  is_active: boolean;
  /** Their newest enrollment, if there is one. */
  program: { uuid: string; name: string } | null;
  last_term: string | null;
}
