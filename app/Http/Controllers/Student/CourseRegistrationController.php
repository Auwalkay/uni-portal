<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\FeeConfiguration;
use App\Models\Invoice;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use App\Models\StudentSession;
use App\Services\AcademicCacheService;
use App\Services\ExamManagementService;
use App\Services\Finance\FeeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CourseRegistrationController extends Controller
{
    /**
     * Display student course registration history.
     */
    public function index()
    {
        $student = Student::where('user_id', Auth::id())->with('program')->firstOrFail();

        $registrations = CourseRegistration::where('student_id', $student->id)
            ->whereHas('course', fn ($q) => $q->where('is_active', true))
            ->with(['session', 'semester', 'course' => fn ($q) => $q->where('is_active', true)])
            ->get();

        $programme = $student->program;
        $overrides = $programme
            ? DB::table('course_programme')->where('programme_id', $programme->id)->pluck('is_compulsory', 'course_id')
            : collect();

        $formattedHistory = [];
        $groupedBySession = $registrations->groupBy('session_id');

        foreach ($groupedBySession as $sessionId => $sessionRegistrations) {
            $session = $sessionRegistrations->first()->session;

            $semesters = $sessionRegistrations->groupBy('semester_id')->map(function ($semesterRegs) use ($student, $overrides) {
                $semester = $semesterRegs->first()->semester;

                return [
                    'id' => $semester->id,
                    'name' => $semester->name,
                    'is_current' => $semester->is_current,
                    'total_units' => $semesterRegs->sum('course.units'),
                    'courses' => $semesterRegs->map(function ($r) use ($student, $overrides) {
                        $course = $r->course;
                        if ($course) {
                            $course->is_compulsory = $course->resolveIsCompulsoryFor($student, $overrides);
                        }
                        return $course;
                    }),
                ];
            })->values();

            $formattedHistory[] = [
                'id' => $session->id,
                'session' => $session->name,
                'is_current' => $session->is_current,
                'semesters' => $semesters,
            ];
        }

        $stream = $student->isPostgraduate() ? 'PG' : 'UG';
        $calendar = $programme?->calendar_type ?: 'semester';
        $currentSession = $student->resolveCurrentSession() ?? Session::current();
        $currentSemester = $currentSession
            ? (AcademicCacheService::getCurrentSemesterForStream($stream, $calendar)
                ?? Semester::where('session_id', $currentSession->id)->where('is_current', true)->first())
            : AcademicCacheService::getCurrentSemester();
        $isSecondSemActive = $currentSemester?->requiresFullFeeClearance() ?? false;

        $userInvoices = Invoice::where('user_id', Auth::id())
            ->get(['id', 'type', 'status', 'paid_amount', 'session_id']);

        $pendingInvoicesCount = $isSecondSemActive
            ? $userInvoices->where('status', '!=', 'paid')->count()
            : $userInvoices->filter(fn ($inv) => ! in_array($inv->status, ['paid', 'partial'], true) && (float) $inv->paid_amount <= 0)->count();

        $schoolFeeStatus = $currentSession
            ? ($userInvoices->first(fn ($inv) => $inv->type === 'school_fee' && (string) $inv->session_id === (string) $currentSession->id)?->status ?? 'unpaid')
            : 'unpaid';

        $isRegistrationOpen = false;
        $registrationClosedReason = null;

        if ($currentSession) {
            if (! $currentSession->registration_enabled) {
                $registrationClosedReason = 'Course registration is currently closed for this academic session. You can still preview and download your registered courses.';
            } else {
                $sessionSemesters = Semester::where('session_id', $currentSession->id)->orderBy('name')->get();
                $isPartial = $schoolFeeStatus === 'partial';
                $locks = $this->getSemesterRegistrationLocks($sessionSemesters, $isPartial);
                $semMap = $this->resolveSessionSemesters($sessionSemesters);
                $thirdSemester = $semMap['3'];
                $allLocked = $locks['1'] && $locks['2'] && (! $thirdSemester || $locks['3']);

                if ($allLocked) {
                    $registrationClosedReason = 'The course registration window has closed for this semester. You can still preview and download your registered courses.';
                } else {
                    $isRegistrationOpen = true;
                }
            }
        }

        return Inertia::render('Student/Courses/Index', [
            'history' => $formattedHistory,
            'student' => $student,
            'schoolFeeStatus' => $schoolFeeStatus,
            'hasPendingInvoices' => $pendingInvoicesCount > 0,
            'isSecondSemester' => $isSecondSemActive,
            'isRegistrationOpen' => $isRegistrationOpen,
            'registrationClosedReason' => $registrationClosedReason,
        ]);
    }

    /**
     * Show course registration form.
     */
    public function create(Request $request)
    {
        $student = Student::where('user_id', Auth::id())->with(['academicDepartment', 'program'])->first();

        if (!$student) {
            return redirect()->route('dashboard')->with('error', 'You are not yet a matriculated student.');
        }

        $currentSession = $student->resolveCurrentSession() ?? Session::current();
        if (!$currentSession) {
            return back()->with('error', 'No active academic session found.');
        }

        if (!$currentSession->registration_enabled) {
            return back()->with('error', 'Course registration is currently closed for this session.');
        }

        $isSummerSession = $currentSession->type === 'summer';
        $paymentInfo = $isSummerSession
            ? ['hasPaid' => true, 'isPartial' => false]
            : $this->resolveSchoolFeePayment((string) Auth::id(), (string) $currentSession->id);

        if (!$paymentInfo['hasPaid']) {
            return redirect()->route('student.payments.index')
                ->with('error', 'You must pay your School Fees for the current session before registering courses.');
        }

        $currentSemester = Semester::where('session_id', $currentSession->id)->where('is_current', true)->first()
            ?? Semester::current();
        $semesters = Semester::where('session_id', $currentSession->id)->orderBy('name')->get();
        $locks = $this->getSemesterRegistrationLocks($semesters, $paymentInfo['isPartial']);
        $semMap = $this->resolveSessionSemesters($semesters);
        $thirdSemester = $semMap['3'];
        $isSummerActive = ($currentSemester?->getSemesterCode() === '3') || $isSummerSession;

        if ($locks['1'] && $locks['2'] && (! $thirdSemester || $locks['3'])) {
            return redirect()->route('student.courses.index')
                ->with('error', 'Course registration is currently closed because the registration window has ended. You can still preview and download your registered courses.');
        }

        $department = $student->academicDepartment;
        if (!$department && !empty($student->department)) {
            $department = \App\Models\Department::where('name', $student->department)->first();
        }

        if (!$department) {
            return back()->with('error', 'No department assigned to your student profile.');
        }

        $programme = $student->program;
        $maxUnits = $isSummerActive
            ? $currentSession->resolveSummerMaxUnits()
            : ($programme ? $programme->max_credit_units : 24);

        $faculties = AcademicCacheService::getAllFaculties(true);
        $departments = AcademicCacheService::getAcademicDepartments(true);
        $programmes = AcademicCacheService::getProgrammes(true);

        $availableCourses = $this->getAvailableCourses($student, $currentSession, $department, $request);

        $registeredCourseRecords = CourseRegistration::where('student_id', $student->id)
            ->where('session_id', $currentSession->id)
            ->when($isSummerActive && $thirdSemester, fn ($q) => $q->where('semester_id', $thirdSemester->id))
            ->whereHas('course', fn ($q) => $q->where('is_active', true))
            ->with(['course' => fn ($q) => $q->where('is_active', true)])
            ->get();

        $registeredCourses = $registeredCourseRecords
            ->pluck('course')
            ->filter();

        $registeredCourseIds = $registeredCourses->pluck('id')->values()->all();

        $summerInvoice = $isSummerActive
            ? Invoice::where('user_id', Auth::id())
                ->where('session_id', $currentSession->id)
                ->where('type', 'summer_fee')
                ->first()
            : null;
        $hasPaidSummer = $summerInvoice && ($summerInvoice->status === 'paid' || (float) $summerInvoice->paid_amount > 0);
        $lockedRegularCourseIds = ($isSummerActive && $hasPaidSummer) ? $registeredCourseIds : [];

        $perCourseFeeConfig = FeeConfiguration::where('session_id', $currentSession->id)
            ->where('is_per_course', true)
            ->where(function ($q) use ($currentSemester) {
                if ($currentSemester) {
                    $q->where('semester_id', $currentSemester->id)->orWhereNull('semester_id');
                }
            })
            ->with('feeType')
            ->first();

        $outcome = app(\App\Services\Academic\CarryoverService::class)->getStudentOutcomeSummary($student);

        return Inertia::render('Student/Courses/Form', [
            'student' => $student,
            'session' => $currentSession,
            'semesters' => $semesters,
            'locks' => $locks,
            'isPartialPayment' => $paymentInfo['isPartial'],
            'faculties' => $faculties,
            'departments' => $departments,
            'programmes' => $programmes,
            'courses' => $availableCourses,
            'carryoverCourses' => $outcome['carryoverCourses'],
            'carryoverCourseIds' => $outcome['carryoverCourseIds'],
            'passedCourseIds' => $outcome['passedCourseIds'],
            'registeredCourses' => $registeredCourses,
            'registeredCourseIds' => $registeredCourseIds,
            'lockedRegularCourseIds' => $lockedRegularCourseIds,
            'isSummerActive' => $isSummerActive,
            'maxUnits' => $maxUnits,
            'summerFeeConfig' => $isSummerActive ? [
                'base_amount' => $currentSession->resolveSummerFeeAmount(),
                'per_course_amount' => $perCourseFeeConfig
                    ? (float) $perCourseFeeConfig->amount
                    : (float) \App\Models\SystemSetting::get('summer_per_course_fee', 0),
                'paid_amount' => $summerInvoice ? (float) ($summerInvoice->paid_amount ?? 0) : 0.0,
            ] : null,
            'perCourseFeeConfig' => $perCourseFeeConfig ? [
                'amount' => (float) $perCourseFeeConfig->amount,
                'is_per_course' => true,
                'fee_type' => $perCourseFeeConfig->feeType,
            ] : null,
            'filters' => [
                'level' => $request->input('level', $student->current_level),
                'faculty_id' => $request->input('faculty_id'),
                'department_id' => $request->input('department_id'),
                'programme_id' => $request->input('programme_id'),
            ],
        ]);
    }

    /**
     * Store student course registration choices.
     */
    public function store(Request $request)
    {
        $request->validate([
            'courses' => 'nullable|array',
            'courses.*' => 'exists:courses,id',
        ]);

        $courseIds = $request->input('courses', []);

        $student = Student::where('user_id', Auth::id())->with('program')->firstOrFail();
        $currentSession = $student->resolveCurrentSession() ?? Session::current();
        if (!$currentSession) {
            abort(404, 'No active session.');
        }

        // Strictly enforce session-level registration closing
        if (!$currentSession->registration_enabled) {
            return back()->with('error', 'Course registration is currently closed for this academic session.');
        }

        $isSummerSession = $currentSession->type === 'summer';
        $paymentInfo = $isSummerSession
            ? ['hasPaid' => true, 'isPartial' => false]
            : $this->resolveSchoolFeePayment((string) Auth::id(), (string) $currentSession->id);

        if (!$paymentInfo['hasPaid']) {
            return redirect()->route('student.payments.index')
                ->with('error', 'You must pay your School Fees for the current session before registering courses.');
        }

        $currentSemester = Semester::where('session_id', $currentSession->id)->where('is_current', true)->first()
            ?? Semester::current();
        $semesters = Semester::where('session_id', $currentSession->id)->get();
        $semMap = $this->resolveSessionSemesters($semesters);
        $firstSemester = $semMap['1'];
        $secondSemester = $semMap['2'];
        $thirdSemester = $semMap['3'];
        $isSummerActive = ($currentSemester?->getSemesterCode() === '3') || $isSummerSession;

        $programme = $student->program;
        $maxUnits = $isSummerActive
            ? $currentSession->resolveSummerMaxUnits()
            : ($programme ? $programme->max_credit_units : 24);

        $selectedCourses = empty($courseIds)
            ? collect()
            : Course::whereIn('id', $courseIds)->where('is_active', true)->get();
        if ($selectedCourses->count() !== count($courseIds)) {
            return back()->with('error', 'One or more selected courses are inactive or no longer available for registration.');
        }
        $firstSemCourses = $selectedCourses->filter(fn ($c) => $this->normalizeCourseSemester($c->semester) === '1');
        $secondSemCourses = $selectedCourses->filter(fn ($c) => $this->normalizeCourseSemester($c->semester) === '2');
        $thirdSemCourses = $selectedCourses->filter(fn ($c) => $this->normalizeCourseSemester($c->semester) === '3');

        $existingRegistrations = CourseRegistration::where('student_id', $student->id)
            ->where('session_id', $currentSession->id)
            ->with('course')
            ->get();

        $outcome = app(\App\Services\Academic\CarryoverService::class)->getStudentOutcomeSummary($student);
        $passedCourseIds = $outcome['passedCourseIds'];
        $carryoverCourseIds = $outcome['carryoverCourseIds'];

        $alreadyRegisteredIds = $existingRegistrations->pluck('course_id')->map(fn ($id) => (string) $id)->all();
        foreach ($selectedCourses as $selectedCourse) {
            $cid = (string) $selectedCourse->id;
            if (in_array($cid, $passedCourseIds, true) && ! in_array($cid, $alreadyRegisteredIds, true)) {
                return back()->with('error', "You have already passed {$selectedCourse->code} and cannot re-register it.");
            }
        }

        // Enforce Locks on Semester-specific changes
        $locks = $this->getSemesterRegistrationLocks($semesters, $paymentInfo['isPartial']);

        if ($isSummerActive && $thirdSemester) {
            if ($locks['3']) {
                return back()->with('error', 'Summer Semester registration is closed and cannot be modified.');
            }

            $summerCourses = $selectedCourses;

            $existingSummerInvoice = Invoice::where('user_id', $student->user_id)
                ->where('session_id', $currentSession->id)
                ->where('type', 'summer_fee')
                ->where(function ($q) {
                    $q->where('status', 'paid')->orWhere('paid_amount', '>', 0);
                })
                ->first();

            if ($existingSummerInvoice) {
                $existingSummerCourseIds = $existingRegistrations
                    ->filter(fn ($r) => (string) $r->semester_id === (string) $thirdSemester->id)
                    ->pluck('course_id')
                    ->map(fn ($id) => (string) $id)
                    ->toArray();
                $newSummerCourseIds = $summerCourses->pluck('id')->map(fn ($id) => (string) $id)->toArray();

                if (! empty(array_diff($existingSummerCourseIds, $newSummerCourseIds))) {
                    return back()->with('error', 'You cannot unregister Summer courses that have already been paid for.');
                }
            }

            if ($summerCourses->isEmpty()) {
                if ($existingSummerInvoice) {
                    return back()->with('error', 'Your Summer Fee has already been paid. Please contact Bursary/Admin to cancel your Summer registration.');
                }
            }

            if ($summerCourses->sum('units') > $maxUnits) {
                return back()->with('error', "Maximum of {$maxUnits} units allowed for Summer Semester.");
            }

            $this->syncCourseRegistrations(
                $student,
                $currentSession,
                $firstSemester,
                $secondSemester,
                collect(),
                collect(),
                $thirdSemester,
                $summerCourses,
                ['1' => true, '2' => true, '3' => false],
                $carryoverCourseIds
            );

            if ($summerCourses->isEmpty()) {
                $pendingSummerInvoices = Invoice::where('user_id', $student->user_id)
                    ->where('session_id', $currentSession->id)
                    ->where('type', 'summer_fee')
                    ->where('status', 'pending')
                    ->where('paid_amount', '<=', 0)
                    ->get();

                foreach ($pendingSummerInvoices as $pendingInv) {
                    $pendingInv->items()->delete();
                    $pendingInv->update(['status' => 'cancelled']);
                    $pendingInv->delete();
                }

                return to_route('student.courses.index')->with('success', 'Summer course registration cleared and pending Summer Fee invoice cancelled.');
            }

            $feeService = app(FeeService::class);
            $invoice = $feeService->generatePerCourseInvoice($student, $currentSession, $thirdSemester, $summerCourses);

            if ($invoice && $invoice->status !== 'paid') {
                $balanceDue = max(0, (float) $invoice->amount - (float) ($invoice->paid_amount ?? 0));
                $msg = (float) ($invoice->paid_amount ?? 0) > 0
                    ? "Additional Summer course(s) added! Please pay the remaining balance of ₦" . number_format($balanceDue, 2) . "."
                    : "Summer course registration submitted! A Summer Fee invoice of ₦" . number_format($invoice->amount, 2) . " (" . $summerCourses->count() . " course(s)) has been generated. Please complete payment.";

                return to_route('student.payments.index')
                    ->with('info', $msg);
            }

            return to_route('student.courses.index')->with('success', 'Summer course registration updated successfully.');
        }

        if (empty($courseIds)) {
            return back()->with('error', 'Please select at least one course.');
        }

        if ($paymentInfo['isPartial'] && ($secondSemCourses->isNotEmpty() || $thirdSemCourses->isNotEmpty())) {
            return back()->with('error', 'Because you made a partial school fee payment, you are only allowed to register for First Semester courses. Full payment of school fees is required to register for Second Semester courses.');
        }

        if ($firstSemCourses->sum('units') > $maxUnits) {
            return back()->with('error', "Maximum of {$maxUnits} units allowed for First Semester.");
        }
        if ($secondSemCourses->sum('units') > $maxUnits) {
            return back()->with('error', "Maximum of {$maxUnits} units allowed for Second Semester.");
        }
        if ($thirdSemCourses->sum('units') > $maxUnits) {
            return back()->with('error', "Maximum of {$maxUnits} units allowed for Third Trimester.");
        }

        $allLocked = $locks['1'] && $locks['2'] && (!$thirdSemester || $locks['3']);
        if ($allLocked) {
            return back()->with('error', 'Course registration is currently closed for all semesters.');
        }

        $existingFirstSemIds = $existingRegistrations->filter(fn ($r) => $this->normalizeCourseSemester($r->course?->semester) === '1')->pluck('course_id')->toArray();
        $newFirstSemIds = $firstSemCourses->pluck('id')->toArray();

        if ($locks['1'] && (array_diff($existingFirstSemIds, $newFirstSemIds) || array_diff($newFirstSemIds, $existingFirstSemIds))) {
            return back()->with('error', 'First Semester registration is closed and cannot be modified.');
        }

        $existingSecondSemIds = $existingRegistrations->filter(fn ($r) => $this->normalizeCourseSemester($r->course?->semester) === '2')->pluck('course_id')->toArray();
        $newSecondSemIds = $secondSemCourses->pluck('id')->toArray();

        if ($locks['2'] && (array_diff($existingSecondSemIds, $newSecondSemIds) || array_diff($newSecondSemIds, $existingSecondSemIds))) {
            return back()->with('error', 'Second Semester registration is closed and cannot be modified.');
        }

        $existingThirdSemIds = $existingRegistrations->filter(fn ($r) => $this->normalizeCourseSemester($r->course?->semester) === '3')->pluck('course_id')->toArray();
        $newThirdSemIds = $thirdSemCourses->pluck('id')->toArray();

        if ($locks['3'] && (array_diff($existingThirdSemIds, $newThirdSemIds) || array_diff($newThirdSemIds, $existingThirdSemIds))) {
            return back()->with('error', 'Third Trimester registration is closed and cannot be modified.');
        }

        $this->syncCourseRegistrations($student, $currentSession, $firstSemester, $secondSemester, $firstSemCourses, $secondSemCourses, $thirdSemester, $thirdSemCourses, $locks, $carryoverCourseIds);

        if ($currentSemester) {
            $perCourseFeeConfig = FeeConfiguration::where('session_id', $currentSession->id)
                ->where('is_per_course', true)
                ->where(function ($q) use ($currentSemester) {
                    $q->where('semester_id', $currentSemester->id)->orWhereNull('semester_id');
                })
                ->first();

            if ($perCourseFeeConfig) {
                $feeService = app(FeeService::class);
                $invoice = $feeService->generatePerCourseInvoice($student, $currentSession, $currentSemester, $selectedCourses);

                if ($invoice && $invoice->status === 'pending') {
                    return to_route('student.payments.index')
                        ->with('info', "Course registration submitted! A per-course fee invoice of ₦" . number_format($invoice->amount, 2) . " (" . $selectedCourses->count() . " courses) has been generated. Please complete payment.");
                }
            }
        }

        return to_route('student.courses.index')->with('success', 'Course registration updated successfully.');
    }

    /**
     * Download course form PDF.
     */
    public function downloadForm(Request $request)
    {
        $student = Student::where('user_id', Auth::id())
            ->with(['user', 'department.faculty', 'program'])
            ->firstOrFail();

        $sessionId = $request->query('session_id');
        $session = $sessionId
            ? Session::findOrFail($sessionId)
            : ($student->resolveCurrentSession() ?? Session::where('is_current', true)->firstOrFail());

        $requestedSemesterId = $request->query('semester_id');
        $targetSemester = null;

        if ($requestedSemesterId === 'all') {
            $targetSemester = null;
        } elseif (! empty($requestedSemesterId)) {
            $targetSemester = Semester::where('session_id', $session->id)->findOrFail($requestedSemesterId);
        } else {
            $targetSemester = Semester::where('session_id', $session->id)->where('is_current', true)->first();
        }

        $includesSummer = ! $targetSemester || $targetSemester->getSemesterCode() === '3';
        $hasUnpaidSummerFee = $includesSummer && Invoice::where('user_id', Auth::id())
            ->where('session_id', $session->id)
            ->where('type', 'summer_fee')
            ->where('status', '!=', 'paid')
            ->exists();

        if ($hasUnpaidSummerFee) {
            return redirect()->route('student.payments.index')
                ->with('error', 'You must complete your Summer Fee payment before downloading your course form.');
        }

        $programme = $student->program;
        $overrides = $programme
            ? DB::table('course_programme')->where('programme_id', $programme->id)->pluck('is_compulsory', 'course_id')
            : collect();

        $registrations = CourseRegistration::where('student_id', $student->id)
            ->where('session_id', $session->id)
            ->when($targetSemester, fn ($q) => $q->where('semester_id', $targetSemester->id))
            ->with(['course.department', 'semester'])
            ->get();

        foreach ($registrations as $reg) {
            if ($reg->course) {
                $reg->course->is_compulsory = $reg->course->resolveIsCompulsoryFor($student, $overrides);
            }
        }

        $groupedRegistrations = $registrations->groupBy(fn ($reg) => $reg->semester?->name ?? 'Semester');

        if ($registrations->isEmpty()) {
            return response("No course registration records found for this session ({$session->name}). Please ensure you have registered courses.", 404);
        }

        $pdf = Pdf::loadView('documents.course_form', [
            'student' => $student,
            'registrations' => $groupedRegistrations,
            'session' => $session,
            'semester' => $targetSemester,
            'total_units' => $registrations->sum('course.units'),
        ]);

        return $pdf->download('Course_Form.pdf');
    }

    /**
     * Download exam docket card PDF.
     */
    public function downloadExamCard(Request $request)
    {
        $student = Student::where('user_id', Auth::id())->firstOrFail();

        $result = ExamManagementService::generateExamCardPdf(
            $student,
            $request->query('session_id'),
            $request->query('semester_id'),
            true
        );

        if (isset($result['error'])) {
            return ($result['status'] ?? 403) === 404
                ? response($result['error'], 404)
                : back()->with('error', $result['error']);
        }

        return $result['pdf']->download($result['filename']);
    }

    // ==========================================
    // HELPER METHODS
    // ==========================================

    private function resolveSchoolFeePayment(string $userId, string $sessionId): array
    {
        return app(FeeService::class)->getSchoolFeeClearance($userId, $sessionId);
    }

    private function isSemesterWindowOpen(?Semester $semester): bool
    {
        if (! $semester) {
            return false;
        }

        $now = now();
        $startsAt = $semester->registration_starts_at ? \Carbon\Carbon::parse($semester->registration_starts_at)->startOfDay() : null;
        $endsAt = $semester->registration_ends_at ? \Carbon\Carbon::parse($semester->registration_ends_at)->endOfDay() : null;

        if (! $startsAt && ! $endsAt) {
            return (bool) $semester->is_current;
        }

        if ($startsAt && $now->lt($startsAt)) {
            return false;
        }

        if ($endsAt && $now->gt($endsAt)) {
            return false;
        }

        return true;
    }

    private function resolveSessionSemesters($semesters): array
    {
        return [
            '1' => $semesters->first(fn ($s) => $s->getSemesterCode() === '1'),
            '2' => $semesters->first(fn ($s) => $s->getSemesterCode() === '2'),
            '3' => $semesters->first(fn ($s) => $s->getSemesterCode() === '3'),
        ];
    }

    private function normalizeCourseSemester(mixed $semester): string
    {
        $val = strtolower(trim((string) $semester));
        if (in_array($val, ['1', 'first', '1st', 'first semester'], true) || str_contains($val, 'first') || str_contains($val, 'trimester 1')) {
            return '1';
        }
        if (in_array($val, ['2', 'second', '2nd', 'second semester'], true) || str_contains($val, 'second') || str_contains($val, 'trimester 2')) {
            return '2';
        }
        if (in_array($val, ['3', 'third', '3rd', 'third semester', 'summer'], true) || str_contains($val, 'third') || str_contains($val, 'trimester 3')) {
            return '3';
        }

        return (string) $semester;
    }

    private function getSemesterRegistrationLocks($semesters, bool $isPartialPayment): array
    {
        $semMap = $this->resolveSessionSemesters($semesters);
        $firstSemester = $semMap['1'];
        $secondSemester = $semMap['2'];
        $thirdSemester = $semMap['3'];

        $locks = [
            '1' => ! $this->isSemesterWindowOpen($firstSemester),
            '2' => ! $this->isSemesterWindowOpen($secondSemester),
            '3' => ! $this->isSemesterWindowOpen($thirdSemester),
        ];

        if (($secondSemester && $secondSemester->is_current) || ($thirdSemester && $thirdSemester->is_current)) {
            $locks['1'] = true;
        }

        if ($thirdSemester && $thirdSemester->is_current) {
            $locks['2'] = true;
        }

        if ($isPartialPayment) {
            $locks['2'] = true;
            $locks['3'] = true;
        }

        return $locks;
    }

    private function getAvailableCourses(Student $student, Session $session, $department, Request $request)
    {
        $query = Course::query()->where('is_active', true);

        // Department must also be active
        $query->whereHas('department', function ($d) {
            $d->where('is_active', true);
        });

        $level = $request->input('level', $student->current_level);
        if ($level) {
            $query->where('level', $level);
        }

        if ($request->filled('programme_id') && $request->programme_id !== 'all') {
            $programmeId = $request->programme_id;
            $query->where(function ($q) use ($programmeId) {
                $q->where('programme_id', $programmeId)
                  ->orWhereExists(function ($sub) use ($programmeId) {
                      $sub->select(DB::raw(1))
                          ->from('course_programme')
                          ->whereColumn('course_programme.course_id', 'courses.id')
                          ->where('course_programme.programme_id', $programmeId);
                  });
            });
        }

        if ($request->filled('department_id') && $request->department_id !== 'all') {
            $query->where('department_id', $request->department_id);
        } elseif ($request->filled('faculty_id') && $request->faculty_id !== 'all') {
            $deptIds = \App\Models\Department::where('faculty_id', $request->faculty_id)
                ->where('is_active', true)
                ->pluck('id');
            $query->whereIn('department_id', $deptIds);
        } else {
            if ($department && $department->is_active) {
                $query->where('department_id', $department->id);
            }
        }

        $courses = $query->with([
            'department',
            'allocations' => function ($q) use ($session) {
                $q->where('session_id', $session->id)->with('staff.user');
            },
        ])->orderBy('semester')->orderBy('code')->get();

        $overrides = $student->program
            ? DB::table('course_programme')
                ->where('programme_id', $student->program->id)
                ->pluck('is_compulsory', 'course_id')
            : collect();

        $courses->transform(function ($course) use ($student, $overrides) {
            $course->is_compulsory = $course->resolveIsCompulsoryFor($student, $overrides);
            return $course;
        });

        return $courses;
    }

    private function syncCourseRegistrations(Student $student, Session $session, ?Semester $firstSemester, ?Semester $secondSemester, $firstSemCourses, $secondSemCourses, ?Semester $thirdSemester = null, $thirdSemCourses = null, array $locks = ['1' => false, '2' => false, '3' => false], array $carryoverCourseIds = []): void
    {
        DB::transaction(function () use ($student, $session, $firstSemester, $secondSemester, $firstSemCourses, $secondSemCourses, $thirdSemester, $thirdSemCourses, $locks, $carryoverCourseIds) {
            $studentSession = StudentSession::firstOrCreate(
                [
                    'student_id' => $student->id,
                    'session_id' => $session->id,
                ],
                [
                    'level' => $student->current_level,
                    'status' => 'active',
                ]
            );

            $openSemesterIds = [];
            if ($firstSemester && empty($locks['1'])) {
                $openSemesterIds[] = $firstSemester->id;
            }
            if ($secondSemester && empty($locks['2'])) {
                $openSemesterIds[] = $secondSemester->id;
            }
            if ($thirdSemester && empty($locks['3'])) {
                $openSemesterIds[] = $thirdSemester->id;
            }

            if (! empty($openSemesterIds)) {
                CourseRegistration::where('student_id', $student->id)
                    ->where('session_id', $session->id)
                    ->whereIn('semester_id', $openSemesterIds)
                    ->delete();
            }

            $registeredById = Auth::id();

            if ($firstSemester && empty($locks['1'])) {
                foreach ($firstSemCourses as $course) {
                    CourseRegistration::create([
                        'student_id' => $student->id,
                        'course_id' => $course->id,
                        'session_id' => $session->id,
                        'semester_id' => $firstSemester->id,
                        'student_session_id' => $studentSession->id,
                        'registered_by' => $registeredById,
                        'registration_source' => 'student',
                        'is_carryover' => in_array((string) $course->id, $carryoverCourseIds, true),
                    ]);
                }
            }

            if ($secondSemester && empty($locks['2'])) {
                foreach ($secondSemCourses as $course) {
                    CourseRegistration::create([
                        'student_id' => $student->id,
                        'course_id' => $course->id,
                        'session_id' => $session->id,
                        'semester_id' => $secondSemester->id,
                        'student_session_id' => $studentSession->id,
                        'registered_by' => $registeredById,
                        'registration_source' => 'student',
                        'is_carryover' => in_array((string) $course->id, $carryoverCourseIds, true),
                    ]);
                }
            }

            if ($thirdSemester && $thirdSemCourses && empty($locks['3'])) {
                foreach ($thirdSemCourses as $course) {
                    CourseRegistration::create([
                        'student_id' => $student->id,
                        'course_id' => $course->id,
                        'session_id' => $session->id,
                        'semester_id' => $thirdSemester->id,
                        'student_session_id' => $studentSession->id,
                        'registered_by' => $registeredById,
                        'registration_source' => 'student',
                        'is_carryover' => in_array((string) $course->id, $carryoverCourseIds, true),
                    ]);
                }
            }
        });

        AcademicCacheService::clearTimetableCache();
    }
}
