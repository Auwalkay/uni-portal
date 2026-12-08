<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\TwoFactorAuthenticationController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('user-password.edit');

    Route::put('settings/password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/Appearance');
    })->name('appearance.edit');

    Route::get('settings/two-factor', [TwoFactorAuthenticationController::class, 'show'])
        ->name('two-factor.show');

    require __DIR__.'/portals/applicant.php';
    require __DIR__.'/portals/student.php';
    require __DIR__.'/portals/staff.php';

    // Exam QR Scanner & Attendance Verification (accessible to staff with scan_exam_cards without requiring access_admin_dashboard)
    Route::prefix('admin')->name('admin.')->middleware(['permission:manage_exams|scan_exam_cards|mark_exam_attendance'])->group(function () {
        Route::get('exams/scanner', [\App\Http\Controllers\Admin\ExamScheduleController::class, 'scanner'])->name('exams.scanner');
        Route::get('exams/verify-pass/{token}', [\App\Http\Controllers\Admin\ExamScheduleController::class, 'verifyPass'])->name('exams.verify_pass');
        Route::post('exams/mark-attendance', [\App\Http\Controllers\Admin\ExamScheduleController::class, 'markAttendance'])->name('exams.mark_attendance');
    });

    // ADMIN & STAFF ROUTES
    Route::prefix('admin')->name('admin.')->middleware(['permission:access_admin_dashboard'])->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');

        require __DIR__.'/portals/admin_academics.php';
        require __DIR__.'/portals/admin_exams.php';
        require __DIR__.'/portals/admin_campus.php';
    });
});
