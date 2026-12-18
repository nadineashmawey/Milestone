<?php

use App\Http\Controllers\AcademicReportController;
use App\Http\Controllers\AccessRequestController;
use App\Http\Controllers\AdminAcademicController;
use App\Http\Controllers\AdminAnnouncementController;
use App\Http\Controllers\AdminDomainController;
use App\Http\Controllers\AdminImportController;
use App\Http\Controllers\AdminOverviewController;
use App\Http\Controllers\AdminProjectBackendController;
use App\Http\Controllers\AdminSupportController;
use App\Http\Controllers\AdminGithubController;
use App\Http\Controllers\AdminSystemController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CourseMaterialController;
use App\Http\Controllers\DataRequestController;
use App\Http\Controllers\GithubEvidenceController;
use App\Http\Controllers\GithubSignInController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\Professor\ProjectController as ProfessorProjectController;
use App\Http\Controllers\ProfessorCourseController;
use App\Http\Controllers\ProfessorExtensionController;
use App\Http\Controllers\ProfessorRiskRadarController;
use App\Http\Controllers\ProfessorSubmissionController;
use App\Http\Controllers\ProfessorTeamController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectLifecycleController;
use App\Http\Controllers\TaAssignmentController;
use App\Http\Controllers\TaPagesController;
use App\Http\Controllers\TaWorkflowController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\WorkController;
use App\Http\Middleware\EnsureAcademicAccountIsActive;
use Illuminate\Support\Facades\Route;

/*
| Every role page sits under its role's prefix and name (student.*, professor.*, ta.*, admin.*) and opens only for
| that role ("role:…" middleware, App\Http\Middleware\EnsureRole). Anyone else gets the access-denied page.
| Shared pages (Home, Help, Profile, Notifications, /ui-kit) keep the visitor's own navbar.
*/

Route::middleware('guest')->group(function () {
    Route::get('/sign-in', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/sign-in', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('login.submit');

    // NFR-11: the code step after the password, for accounts with two-factor authentication on.
    Route::get('/sign-in/code', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('/sign-in/code', [TwoFactorController::class, 'answer'])->middleware('throttle:20,1')->name('two-factor.answer');

    Route::get('/sign-up', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/sign-up', [AuthController::class, 'register'])->middleware('throttle:10,1')->name('register.submit');

    // ACC-5: password reset by email.
    Route::get('/forgot-password', [PasswordController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
});

// ACC-1: the link in the confirmation email. It's signed, so it works without being signed in.
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verify'])
    ->middleware(['signed', 'throttle:10,1'])->name('verification.verify');

Route::post('/sign-out', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

if (app()->environment('local')) {
    Route::view('/ui-kit', 'ui-kit')->name('ui-kit');
}

// ---- Student ----
Route::prefix('student')->name('student.')->middleware(['auth', 'role:student'])->group(function () {
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('/projects/{project}/my-records', [ProjectController::class, 'records'])->whereNumber('project')->name('projects.records');
    Route::post('/projects/{project}/archive', [ProjectLifecycleController::class, 'archive'])->whereNumber('project')->name('projects.archive');
    Route::post('/projects/{project}/restore', [ProjectLifecycleController::class, 'restore'])->whereNumber('project')->name('projects.restore');

    Route::prefix('tasks')->name('tasks.')->group(function () {
        Route::get('/', [ProjectController::class, 'tasks'])->name('index');
        Route::get('/{task}', [ProjectController::class, 'task'])->name('show');
    });
});
// Old addresses of Jana's student pages, kept so bookmarks still work.
Route::redirect('/my-projects', '/student/projects');
Route::redirect('/student-tasks', '/student/tasks');

// ---- Professor ----
Route::prefix('professor')->name('professor.')->middleware(['auth', EnsureAcademicAccountIsActive::class, 'role:professor'])->group(function () {
    Route::get('/reports', [AcademicReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}.csv', [AcademicReportController::class, 'export'])->middleware('throttle:30,1')->name('reports.export');
    Route::get('/reports/{report}.pdf', [AcademicReportController::class, 'pdf'])->middleware('throttle:30,1')->name('reports.pdf');
    Route::get('/calendar-data', [AcademicReportController::class, 'calendar'])->name('calendar.data');
    Route::get('/courses/{course}/export', [ProfessorCourseController::class, 'export'])->name('courses.export');
    Route::get('/courses', [ProfessorCourseController::class, 'index'])->name('courses.index');

    Route::prefix('projects')->name('projects.')->controller(ProfessorProjectController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::get('/{project}', 'show')->whereNumber('project')->name('show');
        Route::get('/{project}/edit', 'edit')->whereNumber('project')->name('edit');
        Route::put('/{project}', 'update')->whereNumber('project')->middleware('throttle:30,1')->name('update');
    });
    Route::prefix('projects/{project}')->name('projects.')->whereNumber('project')->middleware('throttle:20,1')->controller(ProjectLifecycleController::class)->group(function () {
        Route::post('/complete', 'complete')->name('complete');
        Route::post('/archive', 'archive')->name('archive');
        Route::post('/restore', 'restore')->name('restore');
        Route::post('/copy', 'copy')->name('copy');
    });

    Route::get('/submissions/{submission}', [ProfessorSubmissionController::class, 'show'])->name('submissions.show');
    Route::post('/submissions/{submission}/review', [ProfessorSubmissionController::class, 'review'])->name('submissions.review');
    Route::post('/risk-radar/{project}/refresh', [ProfessorRiskRadarController::class, 'refresh'])->middleware('throttle:6,1')->name('risk-radar.refresh');
    Route::post('/extensions', [ProfessorExtensionController::class, 'store'])->name('extensions.store');
    Route::get('/submissions', [ProfessorSubmissionController::class, 'index'])->name('submissions.index');
    Route::get('/risk-radar', [ProfessorRiskRadarController::class, 'index'])->name('risk-radar.index');
    Route::get('/extensions', [ProfessorExtensionController::class, 'index'])->name('extensions.index');

    Route::middleware('auth')->group(function () {
        // Professor Teams (FR-39, FR-41 to FR-45), on the database. Every change asks for confirmation and is audited.
        Route::prefix('teams')->name('teams.')->middleware(['throttle:60,1', 'project.open'])->controller(ProfessorTeamController::class)->group(function () {
            Route::get('/', 'index')->name('index')->withoutMiddleware('throttle:60,1');
            Route::post('/projects/{project}/teams', 'createTeam')->name('create');
            Route::post('/projects/{project}/auto-place', 'autoPlace')->name('auto-place');
            Route::post('/projects/{project}/swap', 'swap')->name('swap');
            Route::post('/projects/{project}/members', 'place')->name('members.add');
            Route::post('/{team}/members/{member}/remove', 'remove')->name('members.remove');
            Route::post('/{team}/members/{member}/move', 'move')->name('members.move');
            Route::post('/{team}/leader', 'leader')->name('leader');
            Route::post('/{team}/rename', 'rename')->name('rename');
            Route::post('/{team}/merge', 'merge')->name('merge');
            Route::post('/{team}/split', 'split')->name('split');
        });
        Route::post('/leave-requests/{leave}', [ProfessorTeamController::class, 'decideLeave'])->middleware(['throttle:60,1', 'project.open'])
            ->name('teams.leave-request');
    });
});

Route::get('/admin/assets/css/{path}', function (string $path) {
    abort_if(str_contains($path, '..'), 404);
    $file = resource_path('css/'.$path);
    abort_unless(is_file($file), 404);

    return response()->file($file, ['Content-Type' => 'text/css; charset=UTF-8']);
})->where('path', '.*')->name('admin.assets.css');

Route::get('/admin/assets/js/{path}', function (string $path) {
    abort_if(str_contains($path, '..'), 404);
    $file = resource_path('js/'.$path);
    abort_unless(is_file($file), 404);

    return response()->file($file, ['Content-Type' => 'text/javascript; charset=UTF-8']);
})->where('path', '.*')->name('admin.assets.js');

// ---- Admin ----
Route::redirect('/admin', '/admin/dashboard');
Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/dashboard', [AdminOverviewController::class, 'show'])->name('dashboard');
    Route::view('/users', 'admin.users')->name('users');
    Route::view('/courses', 'admin.courses')->name('courses');
    Route::view('/projects', 'admin.projects')->name('projects');
    Route::get('/announcements', [AdminAnnouncementController::class, 'index'])->name('announcements');
    Route::view('/audit', 'admin.audit')->name('audit');

    Route::middleware('auth')->group(function () {
        Route::post('/announcements', [AdminAnnouncementController::class, 'store'])->name('announcements.store');
        Route::post('/announcements/{announcement}/retry', [AdminAnnouncementController::class, 'retry'])->name('announcements.retry');

        Route::get('/api/users', [AdminUserController::class, 'index'])->name('api.users.index');
        Route::post('/api/users', [AdminUserController::class, 'store'])->name('api.users.store');
        Route::patch('/api/users/{user}', [AdminUserController::class, 'update'])->name('api.users.update');
        Route::post('/api/users/{user}/deactivate', [AdminUserController::class, 'deactivate'])->name('api.users.deactivate');
        Route::post('/api/users/{user}/activate', [AdminUserController::class, 'activate'])->name('api.users.activate');
        Route::delete('/api/users/{user}', [AdminUserController::class, 'destroy'])->name('api.users.destroy');

        Route::get('/api/domains', [AdminDomainController::class, 'index'])->name('api.domains.index');
        Route::post('/api/domains', [AdminDomainController::class, 'store'])->name('api.domains.store');
        Route::patch('/api/domains/{domain}', [AdminDomainController::class, 'update'])->name('api.domains.update');
        Route::delete('/api/domains/{domain}', [AdminDomainController::class, 'destroy'])->name('api.domains.destroy');

        Route::get('/api/academic', [AdminAcademicController::class, 'index'])->name('api.academic.index');
        Route::get('/api/audit', [AdminOverviewController::class, 'audit'])->name('api.audit');
        Route::post('/api/semesters', [AdminAcademicController::class, 'storeSemester'])->name('api.semesters.store');
        Route::patch('/api/semesters/{semester}', [AdminAcademicController::class, 'updateSemester'])->name('api.semesters.update');
        Route::post('/api/courses', [AdminAcademicController::class, 'storeCourse'])->name('api.courses.store');
        Route::patch('/api/courses/{course}', [AdminAcademicController::class, 'updateCourse'])->name('api.courses.update');
        Route::post('/api/semesters/{semester}/courses', [AdminAcademicController::class, 'assignCourse'])->name('api.semesters.courses.store');
        Route::delete('/api/course-offerings/{offering}/teaching-assistants/{ta}', [AdminAcademicController::class, 'removeTa'])->name('api.offerings.ta.remove');

        Route::get('/api/projects', [AdminProjectBackendController::class, 'index'])->name('api.projects.index');
        Route::post('/api/projects/{project}/transfer', [AdminProjectBackendController::class, 'transfer'])->name('api.projects.transfer');
        Route::post('/api/projects/{project}/archive', [AdminProjectBackendController::class, 'archive'])->name('api.projects.archive');
        Route::post('/api/projects/{project}/restore', [AdminProjectBackendController::class, 'restore'])->name('api.projects.restore');
        Route::delete('/api/projects/{project}', [AdminProjectBackendController::class, 'destroy'])->name('api.projects.destroy');
        Route::post('/api/projects/{project}/teaching-assistants', [AdminProjectBackendController::class, 'assignTa'])->name('api.projects.ta.assign');
        Route::delete('/api/projects/{project}/teaching-assistants/{ta}', [AdminProjectBackendController::class, 'revokeTa'])->name('api.projects.ta.revoke');

        // FR-91: logged, read-only support sessions.
        Route::get('/api/support-sessions', [AdminSupportController::class, 'index'])->name('api.support.index');
        Route::post('/api/projects/{project}/support', [AdminSupportController::class, 'store'])->whereNumber('project')->middleware('throttle:20,1')->name('api.support.store');
        Route::get('/support/{session}', [AdminSupportController::class, 'show'])->name('support.show');
        Route::post('/support/{session}/end', [AdminSupportController::class, 'end'])->name('support.end');

        // NFR-47: system health, recent errors and the problem reports people send.
        Route::get('/system', [AdminSystemController::class, 'show'])->name('system');
        Route::get('/system/github', [AdminGithubController::class, 'show'])->name('github');
        Route::get('/system/github/registered', [AdminGithubController::class, 'registered'])->middleware('throttle:10,1')->name('github.registered');
        Route::patch('/system/reports/{report}', [AdminSystemController::class, 'update'])->name('system.reports.update');

        // NFR-43: corrections people asked for.
        Route::get('/api/data-requests', [DataRequestController::class, 'index'])->name('api.data-requests.index');
        Route::patch('/api/data-requests/{correction}', [DataRequestController::class, 'decide'])->name('api.data-requests.decide');

        // NFR-11: two-factor authentication for the Admin's own account.
        Route::get('/security', [TwoFactorController::class, 'settings'])->name('security');
        Route::post('/security/two-factor', [TwoFactorController::class, 'begin'])->middleware('throttle:10,1')->name('security.begin');
        Route::post('/security/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('security.confirm');
        Route::delete('/security/two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:10,1')->name('security.disable');

        Route::get('/imports', [AdminImportController::class, 'index'])->name('imports');
        Route::get('/imports/template/{type}', [AdminImportController::class, 'template'])
            ->whereIn('type', ['students', 'staff'])
            ->name('imports.template');
        Route::post('/imports/preview', [AdminImportController::class, 'preview'])->name('imports.preview');
        Route::post('/imports/reset', [AdminImportController::class, 'reset'])->name('imports.reset');
        Route::post('/imports/confirm', [AdminImportController::class, 'confirm'])->name('imports.confirm');
        Route::get('/imports/conflicts', [AdminImportController::class, 'conflicts'])->name('imports.conflicts');
        Route::patch('/imports/conflicts/{row}', [AdminImportController::class, 'resolveConflict'])->name('imports.conflicts.resolve');
    });
});

Route::get('/ta/assets/css/{path}', function (string $path) {
    abort_if(str_contains($path, '..'), 404);
    $file = resource_path('css/'.$path);
    abort_unless(is_file($file), 404);

    return response()->file($file, ['Content-Type' => 'text/css; charset=UTF-8']);
})->where('path', '.*')->name('ta.assets.css');

Route::get('/ta/assets/js/{path}', function (string $path) {
    abort_if(str_contains($path, '..'), 404);
    $file = resource_path('js/'.$path);
    abort_unless(is_file($file), 404);

    return response()->file($file, ['Content-Type' => 'text/javascript; charset=UTF-8']);
})->where('path', '.*')->name('ta.assets.js');

// ---- TA ----
Route::redirect('/ta', '/ta/dashboard');
Route::prefix('ta')->name('ta.')->middleware(['auth', 'role:ta'])->group(function () {
    // Real data for the TA's explicitly assigned projects (FR-77 to FR-83).
    Route::middleware('auth')->controller(TaPagesController::class)->group(function () {
        Route::get('/dashboard', 'dashboard')->name('dashboard');
        Route::get('/reviews', 'reviews')->name('reviews');
        Route::get('/submissions/{submission}', 'submission')->name('submissions.show');
        Route::get('/issues', 'issues')->name('issues');
        Route::post('/issues', 'storeIssue')->middleware('throttle:20,1')->name('issues.store');
        Route::post('/issues/{issue}/comments', 'commentIssue')->middleware('throttle:30,1')->name('issues.comment');
        Route::get('/tasks', 'tasks')->name('tasks');
    });
    Route::redirect('/invitations', '/ta/assignments');
    Route::get('/assignments', [TaAssignmentController::class, 'index'])->middleware('auth')->name('assignments');

    Route::prefix('api')->name('api.')->middleware('auth')->controller(TaWorkflowController::class)->group(function () {
        Route::get('/dashboard', 'dashboard')->name('dashboard');
        Route::get('/assignments', 'assignments')->name('assignments');
        Route::get('/tasks', 'tasks')->name('tasks.index');
        Route::post('/tasks', 'storeTask')->name('tasks.store');
        Route::get('/reviews', 'reviews')->name('reviews.index');
        Route::post('/reviews', 'storeReview')->name('reviews.store');
        Route::get('/issues', 'issues')->name('issues.index');
        Route::post('/issues', 'storeIssue')->name('issues.store');
        Route::post('/issues/{issue}/comments', 'comment')->name('issues.comments.store');
    });
});

require __DIR__.'/home.php'; // Home page and Help center. Loaded last, so its "/" replaces the welcome route above.
require __DIR__.'/zina.php'; // Zina's signed-in prototype pages: dashboards, milestones, team and profile.

Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
Route::middleware('auth')->group(function (): void {
    Route::get('/search', GlobalSearchController::class)->middleware('throttle:60,1')->name('global-search');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::patch('/notifications/stored/{id}/read', [NotificationController::class, 'readStored'])->name('notifications.stored.read');
    Route::delete('/notifications/stored/{id}', [NotificationController::class, 'dismissStored'])->name('notifications.stored.dismiss');
    Route::patch('/notifications/{delivery}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::delete('/notifications/{delivery}', [NotificationController::class, 'dismiss'])->name('notifications.dismiss');
});

// FR-95: ask for access to something you opened but can't see. The answer is the same whether or not it exists.
Route::post('/access-requests', AccessRequestController::class)->middleware(['auth', 'throttle:5,1'])->name('access-requests.store');

require __DIR__.'/academic.php';

// The team board, task pages, blockers and project chat (SRS 6.5, FR-74). Shared by students, professors and TAs;
// App\Services\TaskBoard checks what each person may do.
Route::middleware(['auth', EnsureAcademicAccountIsActive::class, 'project.open'])->controller(WorkController::class)->group(function (): void {
    Route::get('/projects/{project}/board', 'board')->name('work.board');
    Route::post('/projects/{project}/teams/{team}/tasks', 'store')->middleware('throttle:60,1')->name('work.tasks.store');
    Route::post('/projects/{project}/teams/{team}/blockers', 'report')->middleware('throttle:20,1')->name('work.blockers.store');
    Route::post('/projects/{project}/teams/{team}/messages', 'say')->middleware('throttle:60,1')->name('work.messages.store');
    Route::post('/projects/{project}/broadcast', 'broadcast')->middleware('throttle:10,1')->name('work.broadcast');
    Route::get('/tasks/{task}', 'show')->name('work.tasks.show');
    Route::patch('/tasks/{task}', 'update')->name('work.tasks.update');
    Route::post('/tasks/{task}/status', 'status')->middleware('throttle:60,1')->name('work.tasks.status');
    Route::post('/tasks/{task}/comments', 'comment')->middleware('throttle:60,1')->name('work.tasks.comments');
    Route::post('/tasks/{task}/files', 'attach')->middleware('throttle:20,1')->name('work.tasks.files');
    Route::get('/task-files/{attachment}', 'file')->name('work.files.show');
    Route::post('/blockers/{blocker}', 'answer')->middleware('throttle:30,1')->name('work.blockers.answer');
});

// FR-101: optional GitHub commits.
Route::get('/teams/{team}/github', [GithubEvidenceController::class, 'show'])->middleware(['auth', EnsureAcademicAccountIsActive::class])->name('teams.github');
Route::middleware(['auth', 'role:student', 'project.open', 'throttle:20,1'])->prefix('teams/{team}/github')->name('work.github.')
    ->controller(GithubEvidenceController::class)->group(function (): void {
        Route::post('/', 'connect')->name('connect');
        Route::delete('/', 'disconnect')->name('disconnect');
        Route::post('/refresh', 'refresh')->name('refresh');
        Route::post('/share', 'share')->name('share');
        Route::delete('/share', 'unshare')->name('unshare');
    });
// Private repositories, and confirming a username: signing in on GitHub.
Route::middleware(['auth', 'role:student', 'throttle:20,1'])->controller(GithubSignInController::class)->group(function (): void {
    Route::get('/github/callback', 'callback')->name('github.callback');
    Route::get('/github/installed', 'installed')->name('github.installed');
    Route::middleware('project.open')->prefix('teams/{team}/github')->name('work.github.')->group(function (): void {
        Route::post('/sign-in/{purpose}', 'start')->whereIn('purpose', ['connect', 'share'])->name('signin');
        Route::get('/choose', 'choose')->name('choose');
        Route::post('/choose', 'pick')->name('pick');
    });
});

// FR-104 to FR-113: the student course assistant, and the course materials it may read.
Route::middleware(['auth', EnsureAcademicAccountIsActive::class])->group(function (): void {
    Route::get('/student/assistant', [AssistantController::class, 'show'])->middleware('role:student')->name('student.assistant.show');
    Route::post('/student/assistant', [AssistantController::class, 'ask'])->middleware(['role:student', 'throttle:10,1'])->name('student.assistant.ask');
    Route::get('/materials/{source}', [CourseMaterialController::class, 'show'])->name('materials.show');
    Route::middleware(['role:professor', 'throttle:20,1'])->name('professor.materials.')->controller(CourseMaterialController::class)->group(function (): void {
        Route::post('/professor/courses/{course}/materials', 'store')->name('store');
        Route::patch('/professor/materials/{source}', 'update')->name('update');
        Route::delete('/professor/materials/{source}', 'destroy')->name('destroy');
    });
});

// FR-73: the calendar, at each role's own address, and personal reminders.
Route::middleware(['auth', EnsureAcademicAccountIsActive::class])->controller(CalendarController::class)->group(function (): void {
    foreach (['student', 'professor', 'ta'] as $role) {
        Route::get('/'.$role.'/calendar', 'index')->middleware('role:'.$role)->name($role.'.calendar.index');
    }
    Route::post('/calendar/reminders', 'store')->middleware(['role:student,professor,ta', 'throttle:30,1'])->name('calendar.reminders.store');
    Route::delete('/calendar/reminders/{reminder}', 'destroy')->middleware('role:student,professor,ta')->name('calendar.reminders.destroy');
});

// The professor answers a TA's issue report (FR-81).
Route::post('/professor/ta-issues/{issue}', [TaPagesController::class, 'updateIssue'])
    ->middleware(['auth', 'role:professor', 'throttle:30,1'])->name('professor.ta-issues.update');
Route::post('/professor/ta-issues/{issue}/comments', [TaPagesController::class, 'commentIssue'])
    ->middleware(['auth', 'role:professor', 'throttle:30,1'])->name('professor.ta-issues.comment');
