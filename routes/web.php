<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LongDaysController;
use App\Http\Controllers\MissingTimeController;
use App\Http\Controllers\MonthApprovalController;
use App\Http\Controllers\OutgoingEmailController;
use App\Http\Controllers\PersonAssignmentController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectAssignmentController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SettingsResetDatabaseController;
use App\Http\Controllers\SettingsTestEmailController;
use App\Http\Controllers\SettingsTestModeController;
use App\Http\Controllers\SubProjectController;
use App\Http\Controllers\TimesheetController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('timesheet', [TimesheetController::class, 'index'])->name('timesheet.index');
    Route::post('timesheet', [TimesheetController::class, 'store'])->name('timesheet.store');
    Route::post('timesheet/repeat', [TimesheetController::class, 'repeat'])->name('timesheet.repeat');
    Route::put('timesheet/{entry}', [TimesheetController::class, 'update'])->name('timesheet.update');
    Route::delete('timesheet/{entry}', [TimesheetController::class, 'destroy'])->name('timesheet.destroy');
});

Route::middleware(['guest', 'signed', 'throttle:6,1'])->group(function () {
    Route::get('invitation/{user}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation/{user}', [InvitationController::class, 'store'])->name('invitation.store');
});

Route::middleware(['auth'])->group(function () {
    Route::get('report', [ReportController::class, 'index'])->name('report.index');

    Route::get('long-days', [LongDaysController::class, 'index'])->name('long-days.index');
    Route::post('long-days/{person}/{date}/review', [LongDaysController::class, 'review'])->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}')->name('long-days.review');
    Route::delete('long-days/{person}/{date}/review', [LongDaysController::class, 'unreview'])->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}')->name('long-days.unreview');
    Route::post('long-days/{person}/{date}/check', [LongDaysController::class, 'check'])->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}')->name('long-days.check');

    Route::get('missing-time', [MissingTimeController::class, 'index'])->name('missing-time.index');
    Route::post('missing-time/{person}/reminder', [MissingTimeController::class, 'remind'])->name('missing-time.reminder');

    Route::get('month-approval', [MonthApprovalController::class, 'index'])->name('month-approval.index');
    Route::get('month-approval/{person}/{month}', [MonthApprovalController::class, 'show'])->where('month', '[0-9]{4}-[0-9]{2}')->name('month-approval.show');
    Route::post('month-approval/{person}/{month}', [MonthApprovalController::class, 'approve'])->where('month', '[0-9]{4}-[0-9]{2}')->name('month-approval.approve');
    Route::delete('month-approval/{person}/{month}', [MonthApprovalController::class, 'unapprove'])->where('month', '[0-9]{4}-[0-9]{2}')->name('month-approval.unapprove');

    Route::resource('people', PersonController::class)->parameters(['people' => 'person'])->except('edit');
    Route::delete('people/{person}/permanent', [PersonController::class, 'forceDestroy'])->name('people.force-destroy');
    Route::post('people/{person}/invitation', [PersonController::class, 'sendInvitation'])->name('people.invitation');
    Route::post('people/{person}/assignments', [PersonAssignmentController::class, 'store'])->name('people.assignments.store');
    Route::put('people/{person}/assignments/{project}', [PersonAssignmentController::class, 'update'])->name('people.assignments.update');
    Route::delete('people/{person}/assignments/{project}', [PersonAssignmentController::class, 'destroy'])->name('people.assignments.destroy');

    Route::resource('activities', ActivityController::class)->except('edit');

    Route::resource('projects', ProjectController::class)->except('edit');
    Route::delete('projects/{project}/permanent', [ProjectController::class, 'forceDestroy'])->name('projects.force-destroy');
    Route::put('projects/{project}/activities', [ProjectActivityController::class, 'update'])->name('projects.activities.update');
    Route::post('projects/{project}/managers', [ProjectAssignmentController::class, 'storeManager'])->name('projects.managers.store');
    Route::delete('projects/{project}/managers/{user}', [ProjectAssignmentController::class, 'destroyManager'])->name('projects.managers.destroy');
    Route::post('projects/{project}/people', [ProjectAssignmentController::class, 'storePerson'])->name('projects.people.store');
    Route::delete('projects/{project}/people/{user}', [ProjectAssignmentController::class, 'destroyPerson'])->name('projects.people.destroy');

    Route::scopeBindings()->group(function () {
        Route::post('projects/{project}/sub-projects', [SubProjectController::class, 'store'])->name('projects.sub-projects.store');
        Route::get('projects/{project}/sub-projects/{subProject}', [SubProjectController::class, 'show'])->name('projects.sub-projects.show');
        Route::put('projects/{project}/sub-projects/{subProject}', [SubProjectController::class, 'update'])->name('projects.sub-projects.update');
        Route::delete('projects/{project}/sub-projects/{subProject}', [SubProjectController::class, 'destroy'])->name('projects.sub-projects.destroy');
        Route::delete('projects/{project}/sub-projects/{subProject}/permanent', [SubProjectController::class, 'forceDestroy'])->name('projects.sub-projects.force-destroy');
    });
});

Route::middleware(['auth'])->group(function () {
    Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::delete('settings/reset-database', SettingsResetDatabaseController::class)->middleware('throttle:3,1')->name('settings.reset-database');
    Route::put('settings/test-mode', SettingsTestModeController::class)->name('settings.test-mode');
    Route::post('settings/test-email', SettingsTestEmailController::class)->middleware('throttle:5,1')->name('settings.test-email');

    Route::get('settings/audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
    Route::get('settings/emails', [OutgoingEmailController::class, 'index'])->name('outgoing-emails.index');
    Route::get('settings/emails/{outgoingEmail}', [OutgoingEmailController::class, 'show'])->name('outgoing-emails.show');

    Route::get('settings/audit-log/{auditLog}', [AuditLogController::class, 'show'])->name('audit-log.show');
});

require __DIR__.'/profile.php';

Route::fallback(fn () => abort(404));
