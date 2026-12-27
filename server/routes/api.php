<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AwardController;
use App\Http\Controllers\ClassController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\CourseViewController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\EnrollmentSubjectController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MicrosoftLoginController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OtherPaymentController;
use App\Http\Controllers\PasswordLinkController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\SchoolController;
use App\Http\Controllers\SchoolDraftController;
use App\Http\Controllers\SeatController;
use App\Http\Controllers\StudentImportController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\SummaryController;
use App\Http\Controllers\TermController;
use App\Http\Controllers\TermEnrollmentController;
use App\Http\Controllers\TodoController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->middleware('website')->group(function () {
    Route::post('microsoft/url', [MicrosoftLoginController::class, 'url'])->middleware('throttle:30,1');
    Route::post('admin/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password');
});

Route::middleware(['auth:web', 'active'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::put('auth/password', [AuthController::class, 'chooseOwnPassword'])->middleware('throttle:password');
});

Route::middleware(['auth:web', 'active', 'own_password'])->group(function () {

    // Home page
    Route::get('announcements', [AnnouncementController::class, 'index']);
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read', [NotificationController::class, 'markRead']);
    Route::delete('notifications', [NotificationController::class, 'destroy']);

    // Messages. Who may write to whom is decided in MessageGuard.
    Route::get('messages', [MessageController::class, 'index']);
    Route::get('messages/contacts', [MessageController::class, 'contacts']);
    Route::post('messages', [MessageController::class, 'store'])->middleware('throttle:messages');
    Route::post('messages/read', [MessageController::class, 'markRead']);
    Route::delete('messages', [MessageController::class, 'destroy']);
    Route::get('messages/{message}', [MessageController::class, 'show']);
    Route::get('messages/{message}/files/{file}', [MessageController::class, 'file'])->withoutScopedBindings()->name('messages.file');
    Route::apiResource('todos', TodoController::class)->except('show');

    Route::apiResource('groups', GroupController::class)->only(['index', 'show']);
    Route::get('awards', [AwardController::class, 'index'])->middleware('role:student,school_admin,super_admin');
    Route::get('mastery', [AwardController::class, 'mastery'])->middleware('role:student');

    // Courses. Who may see or change one is decided in CourseGuard.
    Route::apiResource('courses', CourseController::class)->only(['index', 'show']);
    Route::get('classes/{class}/students', [ClassController::class, 'students']);
    Route::get('classes/{class}/seats', [SeatController::class, 'show']);
    Route::put('classes/{class}/seats/{room}', [SeatController::class, 'update'])->withoutScopedBindings();
    Route::get('classes/{class}/grades', [GradeController::class, 'show']);
    Route::put('classes/{class}/grades', [GradeController::class, 'update']);
    Route::post('courses/{course}/views', [CourseViewController::class, 'store']);
    Route::post('activities/{activity}/finish', [ActivityController::class, 'finish']);
    Route::delete('activities/{activity}/finish', [ActivityController::class, 'unfinish']);

    Route::post('courses/{course}/activities', [ActivityController::class, 'store']);
    Route::put('classes/{class}/activities/{activity}', [ActivityController::class, 'schedule'])->withoutScopedBindings();
    Route::get('calendar', [ActivityController::class, 'calendar']);
    Route::get('activities/overdue', [ActivityController::class, 'overdue'])->middleware('role:student');
    Route::get('activities/to-grade', [ActivityController::class, 'toGrade'])->middleware('role:teacher');
    Route::apiResource('activities', ActivityController::class)->except('store');
    Route::get('activities/{activity}/submissions', [SubmissionController::class, 'index']);
    Route::post('activities/{activity}/submissions', [SubmissionController::class, 'store'])->middleware('throttle:uploads');
    Route::post('activities/{activity}/draft/submit', [SubmissionController::class, 'submitDraft']);
    Route::delete('activities/{activity}/draft', [SubmissionController::class, 'destroyDraft']);
    Route::post('activities/{activity}/quiz', [QuizController::class, 'store']);
    Route::post('activities/{activity}/quiz/start', [QuizController::class, 'start']);
    Route::put('activities/{activity}/quiz/answers', [QuizController::class, 'saveAnswers']);
    Route::patch('submissions/{submission}', [SubmissionController::class, 'grade']);

    // Comments on a section, between a student and whoever grades them, see CommentGuard.
    Route::get('activities/{activity}/comments', [CommentController::class, 'index']);
    Route::post('activities/{activity}/comments', [CommentController::class, 'store'])->middleware('throttle:uploads');
    Route::apiResource('comments', CommentController::class)->only(['update', 'destroy']);
    Route::get('comments/{comment}/files/{file}', [CommentController::class, 'file'])->withoutScopedBindings()->name('comments.file');

    // Resources
    Route::get('files', [FileController::class, 'index']);
    Route::get('files/{file}/download', [FileController::class, 'download']);
    Route::post('locker', [FileController::class, 'storeInLocker'])->middleware('throttle:uploads');
    Route::put('locker/{file}', [FileController::class, 'addToLocker']);
    Route::delete('locker/{file}', [FileController::class, 'removeFromLocker']);

    // Users page. Who may see a profile is decided in ProfileGuard.
    Route::get('profiles/{user}', [ProfileController::class, 'show']);
    Route::get('profiles/{user}/friends', [ProfileController::class, 'friends']);
    Route::get('profiles/{user}/photos', [PhotoController::class, 'index']);
    Route::get('profiles/{user}/portfolio', [PortfolioController::class, 'index']);
    Route::put('settings', [ProfileController::class, 'updateSettings']);
    Route::get('photos/{photo}/image', [PhotoController::class, 'image'])->name('photos.image');
    Route::post('photos', [PhotoController::class, 'store'])->middleware('throttle:uploads');
    Route::apiResource('photos', PhotoController::class)->only(['update', 'destroy']);
    Route::post('portfolio', [PortfolioController::class, 'store'])->middleware('throttle:uploads');
    Route::apiResource('portfolio', PortfolioController::class)->only(['update', 'destroy'])->parameters(['portfolio' => 'item']);
    Route::put('profile', [ProfileController::class, 'updateOwn'])->middleware('throttle:uploads');
    Route::middleware('role:student')->group(function () {
        Route::get('own-enrollments', [TermEnrollmentController::class, 'own']);
        Route::get('own-curriculum', [EnrollmentSubjectController::class, 'curriculum']);
        Route::get('friends', [PeopleController::class, 'friends']);
        Route::get('friend-requests', [PeopleController::class, 'requests']);
        Route::post('friend-requests', [PeopleController::class, 'sendRequest']);
        Route::post('friend-requests/{friendship}/accept', [PeopleController::class, 'accept']);
        Route::delete('friendships/{friendship}', [PeopleController::class, 'remove']);
        Route::get('classmates', [PeopleController::class, 'classmates']);
        Route::get('teachers', [PeopleController::class, 'teachers']);
        Route::get('parents', [PeopleController::class, 'parents']);
    });

    Route::middleware('role:teacher,school_admin,super_admin')->group(function () {
        Route::post('shared-files', [FileController::class, 'share'])->middleware('throttle:uploads');
        Route::put('shared-files/{file}', [FileController::class, 'updateShared']);
        Route::delete('shared-files/{file}', [FileController::class, 'unshare']);
    });

    // Also for cashiers, to choose from in their list.
    Route::middleware('role:school_cashier,school_registrar,school_admin,super_admin')->group(function () {
        Route::apiResource('schools', SchoolController::class)->only('index');
        Route::apiResource('terms', TermController::class)->only('index');
    });

    // The enrollment fee and tuition of approved enrollments, and what students pay for other things. Not for registrars, see PaymentGuard.
    Route::middleware('role:school_cashier,school_admin,super_admin')->prefix('payments')->group(function () {
        Route::get('/', [PaymentController::class, 'index']);
        Route::get('others', [OtherPaymentController::class, 'index']);
        Route::post('others', [OtherPaymentController::class, 'store']);
        Route::post('others/{payment}/void', [OtherPaymentController::class, 'void']);
        Route::get('students', [OtherPaymentController::class, 'students']);
        Route::get('{enrollment}', [PaymentController::class, 'show']);
        Route::post('{enrollment}', [PaymentController::class, 'store']);
        Route::put('{enrollment}/plan', [PaymentController::class, 'updatePlan']);
        Route::post('{enrollment}/{payment}/void', [PaymentController::class, 'void'])->withoutScopedBindings();
    });

    // The admin area. Everyone but super admins only works with their own school, see SchoolGuard and UserGuard.
    Route::middleware('role:school_registrar,school_admin,super_admin')->group(function () {
        Route::get('admin/summary', SummaryController::class);
        Route::apiResource('users', UserController::class)->except('destroy');
        // Without a limit this could be used to find out which emails have an account.
        Route::post('users/check', [UserController::class, 'check'])->middleware('throttle:60,1');
        Route::post('users/{user}/check', [UserController::class, 'check'])->middleware('throttle:60,1');
        Route::post('users/{user}/guardians', [UserController::class, 'addGuardian']);
        Route::delete('users/{user}/guardians/{guardian}', [UserController::class, 'removeGuardian'])->withoutScopedBindings();
        Route::apiResource('groups', GroupController::class)->only(['store', 'update']);
        Route::apiResource('classes', ClassController::class)->only('index');
        Route::apiResource('rooms', RoomController::class)->only(['index', 'show']);
        Route::post('courses/{course}/free-time', [ClassController::class, 'freeTime']);
        Route::put('classes/{class}/schedule', [ClassController::class, 'updateSchedule']);
        Route::get('enrollment/students', [EnrollmentController::class, 'students']);
        Route::post('enrollments', [EnrollmentController::class, 'store']);
        Route::get('places', [PlaceController::class, 'index']);
        Route::get('places/barangays', [PlaceController::class, 'barangays']);
        Route::apiResource('programs', ProgramController::class)->only('index');

        // One student in one term, step by step. Who may do what is in TermEnrollmentGuard.
        Route::get('enrollment/records', [TermEnrollmentController::class, 'records']);
        Route::apiResource('term-enrollments', TermEnrollmentController::class)->only(['index', 'store', 'show', 'destroy'])->parameters(['term-enrollments' => 'enrollment']);
        Route::prefix('term-enrollments/{enrollment}')->group(function () {
            Route::put('start', [TermEnrollmentController::class, 'updateStart']);
            Route::put('student', [TermEnrollmentController::class, 'updateStudent']);
            Route::put('previous-school', [TermEnrollmentController::class, 'updatePreviousSchool']);
            Route::get('subjects', [EnrollmentSubjectController::class, 'show']);
            Route::post('subjects/check', [EnrollmentSubjectController::class, 'check']);
            Route::put('subjects', [EnrollmentSubjectController::class, 'update']);
            // Once they are enrolled.
            Route::get('classes/{class}/others', [EnrollmentSubjectController::class, 'others'])->withoutScopedBindings();
            Route::put('classes/{class}', [EnrollmentSubjectController::class, 'changeClass'])->withoutScopedBindings();
            Route::put('results', [EnrollmentSubjectController::class, 'updateResult']);
            Route::put('documents', [TermEnrollmentController::class, 'updateDocuments'])->middleware('throttle:uploads');
            Route::get('documents/{document}', [TermEnrollmentController::class, 'document']);
            Route::post('submit', [TermEnrollmentController::class, 'submit']);
            Route::post('approve', [TermEnrollmentController::class, 'approve']);
            Route::post('return', [TermEnrollmentController::class, 'giveBack']);
            Route::post('enroll', [TermEnrollmentController::class, 'enroll']);
            Route::post('microsoft-account', [TermEnrollmentController::class, 'makeMicrosoftAccount'])->middleware('throttle:20,1');
        });

        Route::post('students/import', [StudentImportController::class, 'store'])->middleware('throttle:uploads');
        Route::post('classes/{class}/students', [ClassController::class, 'enroll']);
        Route::delete('classes/{class}/students/{student}', [ClassController::class, 'unenroll'])->withoutScopedBindings();
    });

    Route::middleware('role:super_admin')->group(function () {
        Route::post('schools/check', [SchoolController::class, 'check']);
        Route::post('schools/{school}/check', [SchoolController::class, 'check']);
        Route::apiResource('schools', SchoolController::class)->only(['store', 'update']);
        Route::get('schools/{school}/documents/{document}', [SchoolController::class, 'document']);
        Route::apiResource('school-drafts', SchoolDraftController::class)->except('show')->parameters(['school-drafts' => 'draft']);
        Route::get('school-drafts/{draft}/documents/{document}', [SchoolDraftController::class, 'document']);
        Route::apiResource('programs', ProgramController::class)->only(['show', 'store', 'update']);
    });

    Route::middleware('role:school_admin,super_admin')->group(function () {
        Route::get('admin/kpis', KpiController::class);
        Route::apiResource('terms', TermController::class)->only(['store', 'update', 'destroy']);
        Route::get('users/{user}/documents/{document}', [UserController::class, 'document']);
        Route::post('users/{user}/logout', [ProfileController::class, 'logOut']);
        Route::post('users/{user}/password-link', [PasswordLinkController::class, 'store'])->middleware('throttle:20,1');

        Route::apiResource('courses', CourseController::class)->only(['store', 'update', 'destroy']);
        Route::post('courses/{course}/classes', [ClassController::class, 'store']);
        Route::apiResource('classes', ClassController::class)->only(['update', 'destroy']);
        Route::apiResource('rooms', RoomController::class)->only(['store', 'update']);

        // Only admins add modules. Teachers fill them, see ActivityController.
        Route::post('courses/{course}/lessons', [LessonController::class, 'store']);
        Route::apiResource('lessons', LessonController::class)->only(['update', 'destroy']);

        Route::apiResource('announcements', AnnouncementController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('awards', AwardController::class)->only(['store', 'update', 'destroy']);
    });
});
