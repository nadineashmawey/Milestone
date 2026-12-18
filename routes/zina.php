<?php

// Zina: signed-in pages (Student Dashboard, Milestones, Student Team, Professor Dashboard, Profile).
// Loaded from web.php after home.php. Data is stored in the database (App\Services). With nobody signed in,
// the demo account for the dev role switcher's role stands in (App\Support\CurrentUser), outside production only.

use App\Http\Controllers\PrototypeContextController;
use Illuminate\Support\Facades\Route;

Route::post('/prototype/context', [PrototypeContextController::class, 'update'])->name('prototype.context');

// ---- Student dashboard ----
// Added on zina/student-dashboard.
Route::get('/student/dashboard', [App\Http\Controllers\StudentDashboardController::class, 'show'])->middleware('role:student')->name('student.dashboard');
Route::post('/tour', App\Http\Controllers\TourController::class)->middleware('throttle:20,1')->name('tour.seen'); // every role's first-visit tour
Route::get('/student/deadlines.ics', [App\Http\Controllers\StudentDashboardController::class, 'calendar'])->middleware('role:student')->name('student.deadlines.calendar');

// ---- Milestones ----
// Added on zina/milestones.
Route::prefix('/student/projects/{project}/milestones')->name('student.milestones.')->middleware(['role:student', 'project.open'])
    ->controller(App\Http\Controllers\StudentMilestoneController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{milestone}/draft', 'draft')->middleware('throttle:20,1')->name('draft');
        Route::post('/{milestone}/draft/discard', 'discard')->name('discard');
        Route::post('/{milestone}/submit', 'submit')->middleware('throttle:20,1')->name('submit');
        Route::get('/{milestone}/files/{file}', 'file')->name('file');
    });

// ---- Student team ----
// Added on zina/student-team.
Route::prefix('/student/projects/{project}/team')->name('student.team.')->middleware(['role:student', 'project.open'])
    ->controller(App\Http\Controllers\StudentTeamController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        // Academic team formation (TEAM-1–3) and leave requests (TEAM-8).
        Route::post('/requests/{item}/accept', 'act')->name('accept');
        Route::post('/requests/{item}/decline', 'act')->name('decline');
        Route::post('/outgoing', 'act')->middleware('throttle:20,1')->name('send');
        Route::post('/outgoing/{item}/withdraw', 'act')->name('withdraw');
        Route::post('/leave', 'act')->name('leave');
        Route::post('/leave/withdraw', 'act')->name('withdraw-leave');
        // Independent projects (TEAM-12–13).
        Route::post('/invitations', 'act')->middleware('throttle:20,1')->name('invite');
        Route::post('/invitations/{item}/cancel', 'act')->name('cancel-invitation');
        Route::post('/join-requests/{item}/approve', 'act')->name('approve-join');
        Route::post('/join-requests/{item}/decline', 'act')->name('decline-join');
        Route::post('/leadership', 'act')->name('transfer-leadership');
        Route::post('/leave-project', 'act')->name('leave-project');
        Route::post('/members/{item}/remove', 'act')->name('remove-member');
    });

// Joining an independent project with its code or link, and answering invitations (FR-46–47).
Route::get('/join', [App\Http\Controllers\StudentTeamController::class, 'joinCode'])->middleware('role:student')->name('projects.join.code');
Route::prefix('/join/{code}')->name('projects.join')->middleware('role:student')
    ->controller(App\Http\Controllers\StudentTeamController::class)->group(function () {
        Route::get('/', 'join')->name('');
        Route::post('/', 'requestToJoin')->middleware('throttle:10,1')->name('.request');
        Route::post('/invitations/{invitation}/accept', 'answerInvitation')->name('.accept');
        Route::post('/invitations/{invitation}/decline', 'answerInvitation')->name('.decline');
    });

// ---- Professor dashboard ----
// Added on zina/professor-dashboard.
Route::get('/professor/dashboard', [App\Http\Controllers\ProfessorDashboardController::class, 'show'])->middleware('role:professor')->name('professor.dashboard');

// ---- Profile ----
// Added on zina/profile.
Route::get('/profile', [App\Http\Controllers\ProfileController::class, 'edit'])->name('profile.edit');
Route::put('/profile', [App\Http\Controllers\ProfileController::class, 'update'])->middleware('throttle:30,1')->name('profile.update');
Route::post('/profile/corrections', [App\Http\Controllers\DataRequestController::class, 'store'])->middleware(['auth', 'throttle:10,1'])->name('profile.corrections.store');
