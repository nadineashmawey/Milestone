<?php

use App\Http\Controllers\AcademicFileController;
use App\Http\Controllers\MilestoneSubmissionController;
use App\Http\Middleware\EnsureAcademicAccountIsActive;
use App\Http\Requests\ReviewSubmissionRequest;
use App\Models\Submission;
use App\Services\ReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureAcademicAccountIsActive::class])->group(function () {
    Route::get('/academic/files/{attachment}', [AcademicFileController::class, 'show'])->name('academic.files.show');
    Route::get('/academic-updates', function (Request $request) {
        return view('academic.updates', ['updates' => $request->user()->notifications()->paginate(30)]);
    })->name('academic.updates');
    Route::post('/academic-updates/{notification}/read', function (Request $request, string $notification) {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return back();
    })->name('academic.updates.read');
    Route::get('/student/milestone-submissions', [MilestoneSubmissionController::class, 'index'])
        ->middleware('role:student')->name('student.milestone-submissions.index');
    Route::post('/student/milestone-submissions', [MilestoneSubmissionController::class, 'store'])
        ->middleware(['role:student', 'throttle:20,1'])->name('student.milestone-submissions.store');
    Route::post('/ta/submissions/{submission}/review', function (ReviewSubmissionRequest $request, Submission $submission, ReviewService $service) {
        $service->save($request->user(), $submission, $request->validated());

        return back()->with('success', 'Review saved.');
    })->middleware('role:ta')->name('ta.submissions.review');
});
