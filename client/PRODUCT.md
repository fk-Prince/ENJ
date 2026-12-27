# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Students and trainees** open lessons, take quizzes and submit assignments.
- **Teachers and trainers** post lessons, check work and track attendance.
- **School registrars** enroll students of their school, import lists, and keep the accounts of students and parents. They don't see grades or handed-in work. They see payments but can't receive them.
- **Cashiers** (`school_cashier`) receive the payments of students at their school (`/admin/payments`): enrollment fees, tuition and other things like a uniform, and see nothing else in the admin area. Only super admins add them.
- **School admins** (shown as "Local School Administrator") run one school: courses, classes, terms, enrollment, announcements and the accounts of students, teachers and parents.
- **Super admins** (shown as "Administrator") are global and belong to no school. They can do all of that in every school, and are the only ones who change schools and the accounts of admins and registrars.

## Product Purpose

The ENJ eLMS is the online learning system of ENJ Universal Skills Development Institute, Inc. (USDI). It puts lessons, assignments, attendance and class communication in one place.

## Operating Context

ENJ offers senior high school, college, and TESDA / tech-voc programs. One eLMS serves all three.

## Capabilities and Constraints

- Students log in only through Microsoft Entra ID, with accounts the school provides. Teachers can use that too. There is no public registration.
- Everyone who works at a school has a User ID and password for the separate "Admin log in", as on the STI eLMS.
- Staff start without a password. Whoever adds them gets a link, shown once and valid for 3 days, with which they choose their own; it is emailed too when mail is set up. A new link clears the old password and ends every log in. A new role, a new email or turning an account off ends old links, and a new role or email also the linked Microsoft account.
- `SUPER_ADMINS_USE_MICROSOFT=true` in `server/.env` lets super admins log in only with Microsoft, where MFA is switched on. It does nothing until Microsoft log in is set up, so nobody is locked out.
- Student and employee numbers are automatic and never reused: `ST-(school id)-000001` per school, `EMP-(personnel id)-000001` for all staff. Import lists have no student number, students are recognized by their email.
- Every page behind the login shows data from the backend, nothing is made up. `app/middleware/auth.global.ts` asks for a login.
- Admins manage users, courses, groups, awards, announcements and shared files on the website. Users, courses and groups are turned off instead of deleted.
- Only admins add courses and modules (`lessons` in the database). Teachers and admins fill the modules with sections (handouts, plain texts, activities, laboratory exercises and task performances). The whole course shares the sections; teachers only change the ones they added. What an administrator (super admin) adds is in every class by default: the teacher gives it to the students, and only an administrator can change or remove it, or the module or course around it.
- Two kinds of quizzes are graded the moment they are handed in, from right answers set up beforehand: matching (drag answers to questions) and multiple choice (A, B, C, D). One attempt. The right answers never reach a student before that.
- Quizzes can have a time limit in hours and minutes (`activities.time_limit`, in minutes). A student gets the questions only once they start. Their answers are saved while they work. When the time is over the answers are submitted, also when the browser is closed: by `quizzes:submit-expired` each minute (needs the Laravel scheduler), or when someone opens the course.
- Activities, laboratory exercises and task performances take as many submissions as the teacher or admin allows (`max_submissions`, 2 by default). The newest one counts; earlier ones stay readable in `submission_versions`. A student submits a file at once or saves it to submit later. A saved file is private, and nothing else can be submitted before it.
- On every section with a highest score, a student and their teacher can write comments to each other, with files, pictures, voice and video. Classmates and registrars can't read them.
- A course (course code) has many classes. The class code is the year and a letter, like 4A or 4B. The server makes it from the year, nobody types or changes it, and pages show "Course - 4A". A class has one teacher, who can be chosen later, and its students. A section is given to each class separately, with its own due date, and the teacher of the class grades it. A student is in one class of a course each term, so they can take it again.
- Each class belongs to a term (a school year or semester) and to a school. In a closed term nobody enrolls or hands in anymore, but everything stays readable.
- Students, classes and groups belong to one school. Staff work at one or more branches (`personel_school`), super admins look after all of them. Courses, modules, announcements and shared files are for all schools.
- Staff are added on pages of their own in five steps: account, contact, work, qualifications and documents, review. Their schools are chosen in the first step, and the school the list was showing is already ticked. Super admins add anyone at any branch, school admins only teachers at their own branches, registrars and teachers no staff. How a teacher logs in (email, User ID, password link, active) is up to someone who looks after all their branches. The server decides this, in `app/Guard`; the website only hides what is not allowed.
- Every employee has a virtual ID and a one-page slip to print. The slip has the password link only right after it was made. It looks like a registration form: the school with its address, the details, the classes of a teacher in the current term with units, schedule and room, how to log in, and signatures.
- An approved, paid or enrolled student has a registration and assessment form to print from their enrollment: details, subjects with schedule and room, each part of the tuition with what is paid and left, payments and signatures. It shares its layout with the employee slip, in `components/paper`. Students print their own in the student portal.
- The student portal (`/portal`, only for students) has what isn't about learning: home (latest grade, classes today, latest news), grades, class schedule, program curriculum, balances, news, about and FAQs. Schedule and balances are about one term: the one that is going on, unless another is chosen. It has a layout of its own (`layouts/portal.vue`, `components/portal`) with its menu in `utils/appNav.ts`. The eLMS only links to it, in the sidebar and the account menu.
- Teachers enter grades from 0 to 100 per period in the Grades tab of a class, only while its term is open. College has prelim, midterm, pre-finals and finals. Registrars don't see grades. A term with grades can't be deleted.
- The portal can have a domain of its own, from the same project: `PORTAL_URL` for Laravel and `NUXT_PUBLIC_PORTAL_URL` for Nuxt. Its pages are then at `/home`, `/grades` and so on, only students can log in there, and each domain has its own log in. Links between the two go through `linkTo` of `useSite`. Without these values there is one website.
- Employees have a current and a permanent address (JSON columns in `personels`), with the same fields as a school: `AppAddress`. Either can be left out, but not half filled in, and the permanent one can be "Same as the current address".
- The maps show no OpenStreetMap credit, as asked. Their license wants it on a public website.
- Enrollment (`/admin/enrollment`) is one row in `term_enrollments` per student per term, filled in by a registrar or admin in 6 steps: enrollment, student info, previous school, subjects, documents, review. Each step is saved, so a draft can be continued later. It goes from Draft to Pending, For payment (`approved`), Paid and Enrolled, or is Returned for correction with a note. `enrollments` is something else: which class a student is in.
- The account and student number of someone new are made at "Enrolled", with the school email they log in to Microsoft with. Then they are put in the chosen classes too.
- With `MICROSOFT_DOMAIN` filled in, "Enrolled" also makes that email from their name (ana.lopez, then ana.lopez2) and their Microsoft account, with a first password that is shown once and printed on a log in slip (`MicrosoftAccountService`). When Microsoft doesn't answer they are still enrolled, and "Try again" makes the account later; until then nobody gets in with that email. Without the domain the registrar types the email of an account that exists.
- A regular student gets a whole section, an irregular one subjects one by one. The server checks prerequisites, schedule conflicts, the maximum units of the program and subjects passed before. The registrar can allow a problem with a written reason. It suggests irregular after a failed or credited subject, the registrar decides.
- Units and prerequisites belong to a course, the weekly schedule to a class, the maximum units per term to a program (24 unless changed). Whether a student passed a course is recorded by the registrar in step 4 (`subject_results`).
- Required documents depend on the student type (`StudentType::documents()`), confirmed by ENJ. Each is a file or "To follow" with a due date.
- The registrar approves, the cashier receives the enrollment fee, then the registrar checks the payment, section and timetable and enrolls. Only the enrollment fee is needed for that (empty: any amount, 0: nothing). More can be paid at once as a down payment.
- The tuition is the whole amount: the enrollment fee, miscellaneous and the exams are parts of it. A program has an enrollment fee, a miscellaneous fee, and prices per exam or quarter (only the exam itself), per semester, per school year and for the whole program (with both fees in them), each optional. Payments fill the enrollment fee first, then miscellaneous, then the exams. The cashier chooses one per enrollment (`price_plan`), the price is copied then, and the rest can be paid in any amounts, also after the student is enrolled. Someone who paid for a school year or the whole program pays nothing at the next enrollments it covers (`covered_by_id`).
- Every payment has a description. A payment for something else belongs to the student and never counts for an enrollment. A payment is never changed or deleted, only voided with a reason. Once a student is enrolled, the enrollment fee has to stay paid.
- Rooms (`/admin/rooms`) belong to a school and have chairs on a grid ("row-column" in `rooms.chairs`). The order is always school, room, chairs: who works at more schools chooses one first, and the form shows the room and its chairs once the school is known. A floor is never higher than the floors of the school, when those are filled in. They are never deleted, only made inactive. The teacher of a class can give students a chair on the Seat plan tab; nobody has to.
- Classes meet from Monday to Saturday. The units of a course are its hours per week, shared equally over its meetings: 3 units are 3 hours on one day or 1.5 hours on each of two days. So only the start is entered. A room is used by one class at a time, also across terms whose dates overlap.
- A class without a time gets a free time and room by itself when it is added, chosen in an enrollment or gets students (`FreeTimeService`: 7 AM to 9 PM, not when its room, teacher, section or students are busy). Admins and registrars can change the time and room later, and move an enrolled student to another class of the course.
- Each class has its own maximum of students, never more than the chairs of its rooms. It is soft: a full class can still be chosen, but classes with places come first. Only when every class of the course is full, nobody can be added.
- Students and teachers see their weekly timetable in Calendar.
- The school enrolls students, they can't ask for it themselves. That happens in the admin area at `/admin`, which has its pages as tabs instead of a sidebar and is for admins and registrars.
- Home shows students in the to-do list how many assignments are due and how many are overdue, and teachers what waits for a grade in their classes. The Assignments page has the full lists.
- Students answer a multiple choice quiz one question at a time. The list beside it shows which questions have an answer. A matching quiz stays on one page, because its questions share the answers.
- Home shows school admins the numbers of their own school in the current term (enrolled, handed in on time, average score, waiting for a grade). The office has no calendar card or to-do list there.
- For now Home and Dashboard are empty for super admins. `hasPlainUi` in `app/utils/roles.ts` turns that off.
- Super admins have their own sidebar, `superNav` in `app/utils/appNav.ts`: Dashboard, Schools, Rooms, Affiliates, Personnel, Students, Programs, Terms, Classes, Certificates, Announcements, Activity logs and Reports. Affiliates, Certificates, Activity logs and Reports have no page of their own yet. They have no course search in the top bar.
- Adding or changing a school is its own page with 5 steps (`SCHOOL_STEPS` in `app/utils/schools.ts`): Basic info (name, code, status, levels, logo), Location and contact (address, map, phone, email, branch head), Facilities (floors, size, classrooms, maximum students, building), Legal and documents (DepEd School ID, permit, documents) and Review, a summary with Edit links. A school that exists opens at Review.
- Next has the server check the step, and saving checks everything again. Facilities and Legal and documents can be skipped while they are empty. Leaving with unsaved changes asks first. A new school can be saved as a draft, which all super admins see and can finish.
- The address of a school is a province, city and barangay chosen from a list, with a street and ZIP code that can stay empty. The list is that of the Philippine Statistics Authority of June 2026, from the npm package `@aivangogh/ph-address` (MIT). It is in `resources/places.json` on the server and comes through the API.
- A school can have a pin on a map, which also helps to fill in the address. The map is Leaflet with OpenStreetMap tiles and the search is Photon. The browser calls both directly, not through the backend.
- The branch head of a school is only a contact and gets no permissions from it. The status (active, opening soon, inactive) is only a label for now. Schools are never deleted, only made inactive.
- Schools and personnel have documents: a title and a file each, kept as JSON in their `documents` column. Those of a school have a type from a list as title, or "Other" with its own name, and can have an expiry date. Only super admins open those of a school; those of personnel are for admins.
- Every upload of a picture (profile photo, course and module picture, the Photos page) goes through `AppCropper` first.
- Programs are what ENJ offers, like BS Information Technology. Each says how many whole years it takes, 1 to 6, and has a description and its courses. A course is in at least one program and can be in several. A new program can be added together with its courses: new ones by title and code, or ones that exist already. Programs are not tied to a school, term or student, and are never deleted, only made inactive: then no course can be added to them. Super admins manage them, each on pages of its own; school admins only choose from them for a course.
- Logged out, only the landing page opens. Logged in, the landing page goes to Home, for school admins to the admin area for registrars to Enrollment and for cashiers to Payments.
- Everyone has a profile at `/users/{uuid}`, with their own settings, privacy, messages and notifications as tabs. Photos and the portfolio are private until the person shows them.
- Messages have text, pictures, voice recordings, audio and video. Only the two people in a message can open it, not even admins.
- The "Activity" list of a course doesn't say who opened something, to nobody.
- The calendar (`/calendar`) shows everything due as week, month or agenda.
- Not built yet: attendance and the Help page.
- Frontend is Nuxt 4. The backend is Laravel 13 with PostgreSQL in `../server`, with Sanctum cookie authentication and CSRF.
- Undecided: helpdesk contact details, social media links, Entra ID tenant, live course and teacher counts.

## Brand Commitments

- Name: ENJ Universal Skills Development Institute, Inc. Short forms: ENJ, USDI.
- Logo: the round ENJ seal, `app/assets/images/enj-logo.png`.
- Binding reference: the page structure of the STI eLMS landing page (elms.sti.edu), with ENJ's own branding, copy and images. Never reuse STI's logo, photos or illustrations.

## Evidence on Hand

- The seal carries the year 2019, taken here as the founding year (inferred, to be confirmed).
- No student, teacher or course counts, testimonials or campus photos have been supplied. Do not invent them.
- Current photos are stock, not ENJ students or campuses.

## Product Principles

- Logging in is the main thing people come to do. Keep it one click away.
- Write for students first, in plain words.
- Show only facts ENJ has confirmed.
