<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\CourseRegistration;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use App\Services\GradingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class ResultController extends Controller
{
    protected $gradingService;

    public function __construct(GradingService $gradingService)
    {
        $this->gradingService = $gradingService;
    }

    public function index()
    {
        $student = Student::where('user_id', Auth::id())->with('program')->firstOrFail();

        // System configuration settings
        $enforceSchoolFee = filter_var(\App\Models\SystemSetting::get('enforce_school_fee_for_results', false), FILTER_VALIDATE_BOOLEAN);
        $enforceHostelFee = filter_var(\App\Models\SystemSetting::get('enforce_hostel_fee_for_results', false), FILTER_VALIDATE_BOOLEAN);

        // Fetch all unique sessions the student has registered for
        $sessionIds = CourseRegistration::where('student_id', $student->id)
            ->distinct()
            ->pluck('session_id');

        $sessions = Session::whereIn('id', $sessionIds)
            ->orderBy('start_date', 'desc')
            ->get();

        $programme = $student->program;
        $overrides = collect();
        if ($programme) {
            $overrides = \Illuminate\Support\Facades\DB::table('course_programme')
                ->where('programme_id', $programme->id)
                ->pluck('is_compulsory', 'course_id');
        }

        $userId = Auth::id();
        $cacheKey = "student_results_index_{$userId}";

        $data = \Illuminate\Support\Facades\Cache::remember($cacheKey, 600, function () use ($student, $userId, $enforceSchoolFee, $enforceHostelFee, $sessions, $programme, $overrides) {
            // Fix N+1 queries by pre-fetching all school fee, summer fee, and hostel invoices for this student
            $schoolFeeInvoices = collect();
            $summerFeeInvoices = collect();
            if ($enforceSchoolFee) {
                $schoolFeeInvoices = \App\Models\Invoice::where('user_id', $userId)
                    ->where('type', 'school_fee')
                    ->get()
                    ->keyBy('session_id');
                $summerFeeInvoices = \App\Models\Invoice::where('user_id', $userId)
                    ->where('type', 'summer_fee')
                    ->get()
                    ->keyBy('session_id');
            }

            $hostelBookings = collect();
            if ($enforceHostelFee) {
                $hostelBookings = \App\Models\HostelBooking::where('student_id', $student->id)
                    ->with('invoice')
                    ->get()
                    ->keyBy('session_id');
            }

            $history = [];

            // Preload all published course registrations once to eliminate N+1 session loop queries
            $allPublishedRegs = CourseRegistration::where('student_id', $student->id)
                ->where('is_published', true)
                ->with(['course', 'semester'])
                ->get();

            $regsBySession = $allPublishedRegs->groupBy('session_id');

            foreach ($sessions as $session) {
                // Check clearance for this session
                $schoolFeeCleared = true;
                $summerFeeCleared = true;
                if ($enforceSchoolFee) {
                    $schoolFeeInvoice = $schoolFeeInvoices->get($session->id);
                    $summerFeeInvoice = $summerFeeInvoices->get($session->id);
                    $schoolFeeCleared = $session->type === 'summer'
                        ? true
                        : ($schoolFeeInvoice && $schoolFeeInvoice->status === 'paid');
                    if ($summerFeeInvoice) {
                        $summerFeeCleared = $summerFeeInvoice->status === 'paid';
                    } elseif ($session->type === 'summer') {
                        $summerFeeCleared = false;
                    }
                }

                $hostelFeeCleared = true;
                if ($enforceHostelFee) {
                    $hostelBooking = $hostelBookings->get($session->id);
                    if ($hostelBooking) {
                        $hostelInvoice = $hostelBooking->invoice;
                        $hostelFeeCleared = $hostelInvoice && $hostelInvoice->status === 'paid';
                    }
                }

                $sessionData = [
                    'id' => $session->id,
                    'name' => $session->name,
                    'is_current' => $session->is_current,
                    'semesters' => []
                ];

                // Group preloaded registrations for this session by semester name
                $registrationsInSession = $regsBySession->get($session->id, collect())
                    ->groupBy('semester.name');

                foreach ($registrationsInSession as $semesterName => $regs) {
                    $isSummerSem = stripos((string) $semesterName, 'summer') !== false || stripos((string) $semesterName, 'third') !== false;
                    $isSecondSem = \App\Models\Semester::isSubsequentTermName((string) $semesterName);
                    $isBlocked = ($isSecondSem && (!$schoolFeeCleared || !$hostelFeeCleared))
                        || ($isSummerSem && !$summerFeeCleared);

                    foreach ($regs as $reg) {
                        if ($reg->course) {
                            $reg->course->is_compulsory = $reg->course->resolveIsCompulsoryFor($student, $overrides);
                        }
                        if ($isBlocked) {
                            $reg->score = null;
                            $reg->grade = 'Locked';
                            $reg->grade_point = null;
                        }
                    }

                    $gpa = $isBlocked ? 0 : $this->gradingService->calculateGPA($regs);

                    $sessionData['semesters'][] = [
                        'name' => $semesterName,
                        'gpa' => $gpa,
                        'is_blocked' => $isBlocked,
                        'school_fee_cleared' => $schoolFeeCleared,
                        'hostel_fee_cleared' => $hostelFeeCleared,
                        'courses' => $regs
                    ];
                }

                usort($sessionData['semesters'], function ($a, $b) {
                    $rank = function (string $name): int {
                        $lower = strtolower($name);
                        if (str_contains($lower, 'first') || str_contains($lower, 'trimester 1')) return 1;
                        if (str_contains($lower, 'second') || str_contains($lower, 'trimester 2')) return 2;
                        if (str_contains($lower, 'third') || str_contains($lower, 'summer') || str_contains($lower, 'trimester 3')) return 3;
                        return 4;
                    };
                    return $rank($a['name']) <=> $rank($b['name']);
                });

                $history[] = $sessionData;
            }

            // CGPA calculation: reuse preloaded registrations directly without re-querying database

            $cgpaRegs = $allPublishedRegs->filter(function ($reg) use ($enforceSchoolFee, $enforceHostelFee, $schoolFeeInvoices, $hostelBookings) {
                $semesterName = $reg->semester?->name ?? '';
                $isSecondSem = \App\Models\Semester::isSubsequentTermName($semesterName);
                
                if (!$isSecondSem) {
                    return true; // First Sem is never blocked
                }

                // Check clearance in the registration's session
                $schoolFeeCleared = true;
                if ($enforceSchoolFee) {
                    $schoolFeeInvoice = $schoolFeeInvoices->get($reg->session_id);
                    $schoolFeeCleared = $schoolFeeInvoice && $schoolFeeInvoice->status === 'paid';
                }

                $hostelFeeCleared = true;
                if ($enforceHostelFee) {
                    $hostelBooking = $hostelBookings->get($reg->session_id);
                    if ($hostelBooking) {
                        $hostelInvoice = $hostelBooking->invoice;
                        $hostelFeeCleared = $hostelInvoice && $hostelInvoice->status === 'paid';
                    }
                }

                return $schoolFeeCleared && $hostelFeeCleared;
            });

            $cgpa = $cgpaRegs->isEmpty() ? 0 : $this->gradingService->calculateGPA($cgpaRegs);

            return [
                'history' => $history,
                'cgpa' => $cgpa,
                'academic_standing' => $this->gradingService->getAcademicStanding($cgpa, $student),
                'min_graduation_cgpa' => $this->gradingService->getMinimumGraduationCgpa($student),
                'meets_graduation_requirement' => $this->gradingService->meetsGraduationRequirement($cgpa, $student),
            ];
        });

        $outcome = app(\App\Services\Academic\CarryoverService::class)->getStudentOutcomeSummary($student);

        return Inertia::render('Student/Results/Index', [
            ...$data,
            'outstandingCarryovers' => $outcome['carryoverCourses'],
        ]);
    }
}
