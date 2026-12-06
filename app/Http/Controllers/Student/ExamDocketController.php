<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\CourseRegistration;
use App\Models\ExamSchedule;
use App\Models\Invoice;
use App\Services\AcademicCacheService;
use App\Services\ExamManagementService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExamDocketController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $student = $user->student;

        if (!$student) {
            return redirect()->route('dashboard')->with('error', 'Student profile not found.');
        }

        $requestedSemesterId = $request->query('semester_id');
        if ($requestedSemesterId) {
            $currentSemester = \App\Models\Semester::with('session')->find($requestedSemesterId);
        } else {
            $currentSemester = AcademicCacheService::getCurrentSemester()
                ?? ($student->current_semester_id ? \App\Models\Semester::with('session')->find($student->current_semester_id) : \App\Models\Semester::where('is_current', true)->with('session')->first());
        }

        $currentSession = $currentSemester?->session ?? AcademicCacheService::getCurrentSession();

        $semesters = $currentSession ? \App\Models\Semester::where('session_id', $currentSession->id)->orderBy('name')->get() : collect();

        $globalPublished = filter_var(\App\Models\SystemSetting::get('publish_exam_timetable', false), FILTER_VALIDATE_BOOLEAN);
        $hasPublishedExercise = \App\Models\Exam::where('is_published', true)
            ->when($currentSession, fn ($q) => $q->where('session_id', $currentSession->id))
            ->when($currentSemester, fn ($q) => $q->where('semester_id', $currentSemester->id))
            ->exists();

        $hasSchedulesForSemester = $currentSession && $currentSemester
            ? ExamSchedule::where('session_id', $currentSession->id)->where('semester_id', $currentSemester->id)->exists()
            : false;

        $isExamPublished = $hasPublishedExercise || ($globalPublished && $hasSchedulesForSemester);

        // 1. Registered Courses for Student (Current Semester Only)
        $registrations = CourseRegistration::where('student_id', $student->id)
            ->when($currentSession, fn ($q) => $q->where('session_id', $currentSession->id))
            ->when($currentSemester, fn ($q) => $q->where('semester_id', $currentSemester->id))
            ->with(['course', 'semester'])
            ->get();

        $registeredCourseIds = $registrations->pluck('course_id');

        // 2. Exam Schedules for Registered Courses (Current Semester Only, Keyed by course_id)
        $examSchedules = $isExamPublished ? ExamSchedule::whereIn('course_id', $registeredCourseIds)
            ->when($currentSession, fn ($q) => $q->where('session_id', $currentSession->id))
            ->when($currentSemester, fn ($q) => $q->where('semester_id', $currentSemester->id))
            ->orderBy('exam_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get()
            ->keyBy('course_id') : collect([]);

        $schedules = $registrations->map(function ($reg) use ($examSchedules) {
            $course = $reg->course;
            $schedule = $course ? $examSchedules->get($course->id) : null;

            return [
                'id' => $reg->id,
                'course_id' => $course?->id,
                'course' => $course,
                'exam_date' => $schedule?->exam_date ? $schedule->exam_date->format('Y-m-d') : null,
                'start_time' => $schedule?->start_time,
                'end_time' => $schedule?->end_time,
                'venue' => $schedule?->venue ?? 'TBA',
                'exam_type' => $schedule?->exam_type ?? 'FINAL',
            ];
        })->values();

        // 3. Fee Clearance Checks
        $isSecondSem = $currentSemester?->requiresFullFeeClearance() ?? false;
        $isSummerSession = $currentSession?->type === 'summer';
        $isSummerSemester = ($currentSemester?->getSemesterCode() === '3') || $isSummerSession;

        // Auto-cancel 0-paid expired pending invoices so they don't block clearance (school/summer fees never expire or auto-cancel)
        Invoice::where('user_id', $user->id)
            ->where('status', 'pending')
            ->where('paid_amount', '<=', 0)
            ->where('due_date', '<', now())
            ->whereNotIn('type', ['school_fee', 'summer_fee'])
            ->update(['status' => 'cancelled']);

        if ($isSummerSession) {
            $pendingInvoicesCount = Invoice::where('user_id', $user->id)
                ->whereNotIn('status', ['paid', 'cancelled'])
                ->count();

            $hasSummerFeePaid = Invoice::where('user_id', $user->id)
                ->where('type', 'summer_fee')
                ->when($currentSession, fn ($q) => $q->where('session_id', $currentSession->id))
                ->where('status', 'paid')
                ->exists();

            $isFeeCleared = ($pendingInvoicesCount === 0 && $hasSummerFeePaid);
        } elseif ($isSecondSem) {
            // Second / Summer Semester: Require 100% FULL payment ('paid') for all fees.
            // Partial payments trigger the pending fee warning.
            $pendingInvoicesCount = Invoice::where('user_id', $user->id)
                ->whereNotIn('status', ['paid', 'cancelled'])
                ->count();

            $hasSchoolFeePaid = Invoice::where('user_id', $user->id)
                ->where('type', 'school_fee')
                ->when($currentSession, fn ($q) => $q->where('session_id', $currentSession->id))
                ->where('status', 'paid')
                ->exists();

            $hasSummerFeeCleared = ! $isSummerSemester || Invoice::where('user_id', $user->id)
                ->where('type', 'summer_fee')
                ->when($currentSession, fn ($q) => $q->where('session_id', $currentSession->id))
                ->where('status', 'paid')
                ->exists();

            $isFeeCleared = ($pendingInvoicesCount === 0 && $hasSchoolFeePaid && $hasSummerFeeCleared);
        } else {
            // First Semester: Invoices with status 'paid' or 'partial' (or paid_amount > 0) are Accepted & CLEARED.
            // Partial payments do NOT trigger the fee warning in First Semester.
            $pendingInvoicesCount = Invoice::where('user_id', $user->id)
                ->whereNotIn('status', ['paid', 'partial', 'cancelled'])
                ->where('paid_amount', '<=', 0)
                ->where(function ($q) {
                    $q->whereNull('due_date')->orWhere('due_date', '>=', now());
                })
                ->count();

            $hasSchoolFeeCleared = Invoice::where('user_id', $user->id)
                ->where('type', 'school_fee')
                ->when($currentSession, fn ($q) => $q->where('session_id', $currentSession->id))
                ->whereIn('status', ['paid', 'partial'])
                ->exists();

            $isFeeCleared = ($pendingInvoicesCount === 0 && $hasSchoolFeeCleared);
        }

        // 4. Attendance Clearance Check (Global setting or per-exercise toggle)
        $activeExam = \App\Models\Exam::when($currentSession, fn ($q) => $q->where('session_id', $currentSession->id))
            ->when($currentSemester, fn ($q) => $q->where('semester_id', $currentSemester->id))
            ->latest()
            ->first();

        $globalEnforceAttendance = filter_var(\App\Models\SystemSetting::get('enforce_attendance_for_exam_docket', false), FILTER_VALIDATE_BOOLEAN);
        $examEnforceAttendance = (bool) ($activeExam?->enforce_attendance_clearance ?? false);
        $enforceAttendance = $globalEnforceAttendance || $examEnforceAttendance;
        $minAttendanceRate = $examEnforceAttendance
            ? (float) ($activeExam->min_attendance_percentage ?? 75)
            : (float) \App\Models\SystemSetting::get('attendance_exam_docket_min_percentage', 75);
        $isAttendanceCleared = true;
        $attendanceRate = null;

        if ($enforceAttendance && $currentSession && $registeredCourseIds->isNotEmpty()) {
            $attStats = \App\Models\StudentCourseAttendance::where('student_id', $student->id)
                ->where('session_id', $currentSession->id)
                ->whereIn('course_id', $registeredCourseIds)
                ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as attended")
                ->first();

            $totalLectures = (int) ($attStats->total ?? 0);
            $attendedLectures = (int) ($attStats->attended ?? 0);

            if ($totalLectures > 0) {
                $attendanceRate = round(($attendedLectures / $totalLectures) * 100, 1);
                $isAttendanceCleared = ($attendanceRate >= $minAttendanceRate);
            }
        }

        $hasRegistrations = ($registeredCourseIds->count() > 0);
        $isCleared = $isFeeCleared && $hasRegistrations && $isAttendanceCleared;

        // 5. Generate Security Verification Hash / Payload
        $docketToken = ExamManagementService::generatePassToken($student, $currentSession, $currentSemester);
        $verificationQrData = json_encode([
            'matric' => $student->matric_number ?? $student->matriculation_number,
            'name' => $user->name,
            'session' => $currentSession?->name ?? 'Current',
            'cleared' => $isCleared,
            'token' => $docketToken,
        ]);
        $verifyUrl = route('admin.exams.verify_pass', $docketToken);
        $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=' . urlencode($docketToken);

        $globalDocketEnabled = filter_var(\App\Models\SystemSetting::get('enable_exam_card_download', true), FILTER_VALIDATE_BOOLEAN);
        $docketAccessEnabled = $globalDocketEnabled && ($activeExam ? (bool) $activeExam->docket_printing_enabled : true);

        return Inertia::render('Student/Exams/Docket', [
            'student' => [
                'id' => $student->id,
                'name' => $user->name,
                'email' => $user->email,
                'matric_number' => $student->matric_number ?? $student->matriculation_number ?? 'N/A',
                'department' => $student->department?->name ?? 'N/A',
                'programme' => $student->programme?->name ?? $student->program?->name ?? 'N/A',
                'level' => $student->current_level ?? $student->level ?? '100',
                'gender' => $student->gender ?? 'N/A',
                'passport_photo' => $student->passport_photo_path ? asset('storage/' . $student->passport_photo_path) : null,
            ],
            'session' => $currentSession,
            'semester' => $currentSemester,
            'semesters' => $semesters,
            'schedules' => $schedules,
            'clearance' => [
                'is_cleared' => $isCleared,
                'fee_cleared' => $isFeeCleared,
                'course_reg_cleared' => $hasRegistrations,
                'attendance_cleared' => $isAttendanceCleared,
                'attendance_enforced' => $enforceAttendance,
                'attendance_rate' => $attendanceRate,
                'min_attendance_rate' => $minAttendanceRate,
                'registered_courses_count' => $registeredCourseIds->count(),
                'pending_invoices_count' => $pendingInvoicesCount,
                'docket_printing_enabled' => $activeExam ? (bool) $activeExam->docket_printing_enabled : true,
            ],
            'verificationQrData' => $verificationQrData,
            'qrCodeUrl' => $qrCodeUrl,
            'docketToken' => $docketToken,
            'isPublished' => $isExamPublished,
            'docketAccessEnabled' => $docketAccessEnabled,
        ]);
    }
}
