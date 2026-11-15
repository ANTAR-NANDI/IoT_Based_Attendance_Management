<?php

use App\Http\Controllers\AttendanceSettingController;
use App\Http\Controllers\Auth\LoginSessionController;
use App\Http\Controllers\Auth\PasswordResetOtpController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\EmployeeAttendanceController;
use App\Http\Controllers\FacultyStatisticsController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DesignationController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\CampusAttendanceController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\RosterAssignmentController;
use App\Http\Controllers\RoutineImportController;
use App\Http\Controllers\RosterLocationController;
use App\Http\Controllers\RosterPersonController;
use App\Http\Controllers\RosterReportController;
use App\Http\Controllers\RosterLocationReportController;
use App\Http\Controllers\RosterTeacherReportController;
use App\Http\Controllers\TeacherMonthlyReportController;
use App\Http\Controllers\RosterRotationController;
use App\Http\Controllers\RosterSettingController;
use App\Http\Controllers\RosterShiftController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginSessionController::class, 'create'])->name('login');
    Route::post('/login', [LoginSessionController::class, 'store'])->name('login.post');
    Route::get('/forgot-password', [PasswordResetOtpController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetOtpController::class, 'send'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password', [PasswordResetOtpController::class, 'showResetForm'])->name('password.otp.form');
    Route::post('/reset-password', [PasswordResetOtpController::class, 'reset'])->middleware('throttle:8,1')->name('password.otp.reset');
});

Route::middleware('auth')->group(function () {
    Route::get('/my-profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/my-profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/my-attendance', [EmployeeAttendanceController::class, 'index'])->middleware('role:employee')->name('employee.attendance');
    Route::get('/my-attendance/report', [EmployeeAttendanceController::class, 'report'])->middleware('role:employee')->name('employee.attendance.report');
    Route::get('/my-attendance/pdf', [EmployeeAttendanceController::class, 'exportPdf'])->middleware('role:employee')->name('employee.attendance.pdf');

    Route::middleware('role:admin,superadmin')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('dashboard/campus-attendance/settings', [CampusAttendanceController::class, 'settings'])->name('campus-attendance.settings');
    Route::put('dashboard/campus-attendance/settings', [CampusAttendanceController::class, 'updateSettings'])->name('campus-attendance.settings.update');
    Route::get('dashboard/reports/campus-attendance', [CampusAttendanceController::class, 'report'])->name('campus-attendance.report');
    Route::put('dashboard/reports/campus-attendance/{personId}/approval', [CampusAttendanceController::class, 'saveApproval'])->name('campus-attendance.approval');
    Route::get('/dashboard/attendance-settings', [AttendanceSettingController::class, 'edit'])->name('attendance-settings.edit');
    Route::put('/dashboard/attendance-settings', [AttendanceSettingController::class, 'update'])->name('attendance-settings.update');
    Route::resource('dashboard/devices', DeviceController::class)->except('show');
    Route::resource('dashboard/departments', DepartmentController::class);
    Route::resource('dashboard/designations', DesignationController::class);
    Route::resource('dashboard/batches', BatchController::class)->except('show')->names('batches');
    Route::resource('dashboard/subjects', SubjectController::class)->except('show')->names('subjects');
    Route::resource('dashboard/holidays', HolidayController::class)->except('show')->names('holidays');
    Route::put('dashboard/holidays/weekly-settings', [HolidayController::class, 'updateWeeklySettings'])->name('holidays.weekly-settings.update');
    Route::resource('dashboard/roster/people', RosterPersonController::class)->except('show')->names('roster.people');
    Route::get('dashboard/roster/people/{id}/statistics', [FacultyStatisticsController::class, 'show'])->name('roster.people.statistics');
    Route::resource('dashboard/roster/locations', RosterLocationController::class)->except('show', 'destroy')->names('roster.locations');
    Route::resource('dashboard/roster/shifts', RosterShiftController::class)->except('show', 'destroy')->names('roster.shifts');
    Route::get('dashboard/roster/settings', [RosterSettingController::class, 'edit'])->name('roster.settings.edit');
    Route::put('dashboard/roster/settings', [RosterSettingController::class, 'update'])->name('roster.settings.update');
    Route::resource('dashboard/roster/assignments', RosterAssignmentController::class)->except('show')->names('roster.assignments');
    Route::get('dashboard/roster/assignments/multiple/create', [RosterAssignmentController::class, 'createMultiple'])->name('roster.assignments.create-multiple');
    Route::post('dashboard/roster/assignments/multiple', [RosterAssignmentController::class, 'storeMultiple'])->name('roster.assignments.store-multiple');
    Route::get('dashboard/roster/assignments/import', [RoutineImportController::class, 'create'])->name('roster.assignments.import.create');
    Route::post('dashboard/roster/assignments/import', [RoutineImportController::class, 'store'])->name('roster.assignments.import.store');
    Route::get('dashboard/roster/assignments/import/template', [RoutineImportController::class, 'template'])->name('roster.assignments.import.template');
    Route::get('dashboard/roster/security-rotation', [RosterRotationController::class, 'create'])->name('roster.rotation.create');
    Route::post('dashboard/roster/security-rotation', [RosterRotationController::class, 'store'])->name('roster.rotation.store');
    Route::get('dashboard/reports/roster-attendance', [RosterReportController::class, 'index'])->name('reports.roster-attendance');
    Route::get('dashboard/reports/roster-attendance/pdf', [RosterReportController::class, 'exportPdf'])->name('reports.roster-attendance.pdf');
    Route::get('dashboard/reports/room-attendance', [RosterLocationReportController::class, 'index'])->name('reports.room-attendance');
    Route::get('dashboard/reports/room-attendance/pdf', [RosterLocationReportController::class, 'exportPdf'])->name('reports.room-attendance.pdf');
    Route::get('dashboard/reports/teacher-attendance', [RosterTeacherReportController::class, 'index'])->name('reports.teacher-attendance');
    Route::get('dashboard/reports/teacher-attendance/pdf', [RosterTeacherReportController::class, 'exportPdf'])->name('reports.teacher-attendance.pdf');
    Route::get('dashboard/reports/teacher-monthly', [TeacherMonthlyReportController::class, 'index'])->name('reports.teacher-monthly');
    });
    Route::post('/logout', [LoginSessionController::class, 'destroy'])->name('logout');
});
