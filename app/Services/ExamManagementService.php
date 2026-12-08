<?php

namespace App\Services;

use App\Models\CourseRegistration;
use App\Models\ExamAttendance;
use App\Models\ExamInvigilator;
use App\Models\ExamSchedule;
use App\Models\Invoice;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ExamManagementService
{
    /**
     * Detect hall venue conflicts efficiently for a given academic session and semester.
     */
    public function detectVenueConflicts(?string $sessionId = null, ?string $semesterId = null): array
    {
        $conflicts = [];
        
        $conflictCandidateKeys = DB::table('exam_schedules')
            ->select('venue', 'exam_date')
            ->when($sessionId, fn ($q) => $q->where('session_id', $sessionId))
            ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
            ->groupBy('venue', 'exam_date')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($conflictCandidateKeys->isEmpty()) {
            return $conflicts;
        }

        $venues = $conflictCandidateKeys->pluck('venue')->unique()->toArray();
        $dates = $conflictCandidateKeys->pluck('exam_date')->unique()->toArray();

        $candidateSchedules = ExamSchedule::select('id', 'reference_id', 'venue', 'exam_date', 'start_time', 'end_time', 'session_id', 'semester_id')
            ->whereIn('venue', $venues)
            ->whereIn('exam_date', $dates)
            ->when($sessionId, fn ($q) => $q->where('session_id', $sessionId))
            ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
            ->get()
            ->groupBy(fn ($item) => $item->venue . '|' . ($item->exam_date ? $item->exam_date->format('Y-m-d') : ''));

        foreach ($candidateSchedules as $group) {
            $count = $group->count();
            if ($count < 2) {
                continue;
            }

            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $s1 = $group[$i];
                    $s2 = $group[$j];
                    if (($s1->start_time < $s2->end_time) && ($s1->end_time > $s2->start_time)) {
                        $conflicts[] = [
                            'venue' => $s1->venue,
                            'date' => $s1->exam_date ? $s1->exam_date->format('Y-m-d') : '',
                            'exam1' => $s1->reference_id,
                            'exam2' => $s2->reference_id,
                        ];
                    }
                }
            }
        }

        return $conflicts;
    }

    /**
     * Detect all read-only exam scheduling conflicts and capacity warnings
     * (venue clashes, invigilator double-bookings, student timetable clashes, and capacity deficits).
     */
    public function detectAllConflicts(?string $sessionId = null, ?string $semesterId = null): array
    {
        $cacheKey = 'exam_all_conflicts_' . ($sessionId ?? 'all') . '_' . ($semesterId ?? 'all');

        return Cache::remember($cacheKey, 60, function () use ($sessionId, $semesterId) {
            return $this->computeAllConflicts($sessionId, $semesterId);
        });
    }

    public static function clearConflictCache(?string $sessionId = null, ?string $semesterId = null): void
    {
        Cache::forget('exam_all_conflicts_' . ($sessionId ?? 'all') . '_' . ($semesterId ?? 'all'));
        Cache::forget('exam_all_conflicts_all_all');
    }

    protected function computeAllConflicts(?string $sessionId = null, ?string $semesterId = null): array
    {
        $venueConflicts = $this->detectVenueConflicts($sessionId, $semesterId);

        // 1. Invigilator double-booking detection
        $invigilatorConflicts = [];
        $invigilatorRows = ExamInvigilator::with([
            'staff.user:id,name',
            'schedule:id,reference_id,course_id,venue,exam_date,start_time,end_time,session_id,semester_id',
            'schedule.course:id,code',
        ])
            ->whereHas('schedule', fn ($q) => $q
                ->when($sessionId, fn ($sq) => $sq->where('session_id', $sessionId))
                ->when($semesterId, fn ($sq) => $sq->where('semester_id', $semesterId))
            )
            ->get()
            ->filter(fn ($row) => $row->schedule && $row->schedule->exam_date)
            ->groupBy(fn ($row) => $row->staff_id . '|' . $row->schedule->exam_date->format('Y-m-d'));

        foreach ($invigilatorRows as $group) {
            $items = $group->values();
            $count = $items->count();
            if ($count < 2) {
                continue;
            }
            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $s1 = $items[$i]->schedule;
                    $s2 = $items[$j]->schedule;
                    if ($s1->id !== $s2->id && ($s1->start_time < $s2->end_time) && ($s1->end_time > $s2->start_time)) {
                        $invigilatorConflicts[] = [
                            'staff_name' => $items[$i]->staff?->user?->name ?? 'Staff',
                            'date' => $s1->exam_date->format('Y-m-d'),
                            'exam1' => ($s1->course?->code ?? $s1->reference_id) . " ({$s1->venue})",
                            'exam2' => ($s2->course?->code ?? $s2->reference_id) . " ({$s2->venue})",
                        ];
                    }
                }
            }
        }

        // 2. Student timetable clash detection (two overlapping courses sharing registered students)
        $studentConflicts = [];
        $schedulesByDate = ExamSchedule::with('course:id,code,title')
            ->select('id', 'reference_id', 'course_id', 'venue', 'exam_date', 'start_time', 'end_time', 'session_id', 'semester_id')
            ->when($sessionId, fn ($q) => $q->where('session_id', $sessionId))
            ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
            ->whereNotNull('exam_date')
            ->get()
            ->groupBy(fn ($s) => $s->exam_date->format('Y-m-d'));

        $checkedCoursePairs = [];
        foreach ($schedulesByDate as $date => $daySchedules) {
            $items = $daySchedules->values();
            $count = $items->count();
            if ($count < 2) {
                continue;
            }
            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $s1 = $items[$i];
                    $s2 = $items[$j];
                    if ($s1->course_id === $s2->course_id) {
                        continue;
                    }
                    if (($s1->start_time < $s2->end_time) && ($s1->end_time > $s2->start_time)) {
                        $pairIds = [$s1->course_id, $s2->course_id];
                        sort($pairIds);
                        $pairKey = $date . '|' . implode('|', $pairIds);
                        if (isset($checkedCoursePairs[$pairKey])) {
                            continue;
                        }
                        $checkedCoursePairs[$pairKey] = true;

                        $sharedCount = DB::table('course_registrations as cr1')
                            ->join('course_registrations as cr2', function ($join) use ($s2) {
                                $join->on('cr1.student_id', '=', 'cr2.student_id')
                                    ->where('cr2.course_id', '=', $s2->course_id);
                                if ($s2->session_id) {
                                    $join->where('cr2.session_id', '=', $s2->session_id);
                                }
                            })
                            ->where('cr1.course_id', $s1->course_id)
                            ->when($s1->session_id, fn ($q) => $q->where('cr1.session_id', $s1->session_id))
                            ->distinct('cr1.student_id')
                            ->count('cr1.student_id');

                        if ($sharedCount > 0) {
                            $studentConflicts[] = [
                                'date' => $date,
                                'course1' => $s1->course?->code ?? $s1->reference_id,
                                'course2' => $s2->course?->code ?? $s2->reference_id,
                                'affected_students' => $sharedCount,
                            ];
                        }
                    }
                }
            }
        }

        // 3. Capacity warnings (registered students > total scheduled hall capacity for the course)
        $capacityWarnings = [];
        $courseSchedules = ExamSchedule::with('course:id,code,title')
            ->select('course_id', 'session_id', 'semester_id', DB::raw('SUM(COALESCE(max_capacity, 0)) as total_capacity'))
            ->when($sessionId, fn ($q) => $q->where('session_id', $sessionId))
            ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
            ->groupBy('course_id', 'session_id', 'semester_id')
            ->get();

        if ($courseSchedules->isNotEmpty()) {
            $regCounts = CourseRegistration::select('course_id', 'session_id', DB::raw('COUNT(DISTINCT student_id) as registered_count'))
                ->whereIn('course_id', $courseSchedules->pluck('course_id')->unique())
                ->when($sessionId, fn ($q) => $q->where('session_id', $sessionId))
                ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
                ->groupBy('course_id', 'session_id')
                ->get()
                ->keyBy(fn ($r) => $r->course_id . '|' . $r->session_id);

            foreach ($courseSchedules as $cs) {
                $reg = $regCounts->get($cs->course_id . '|' . $cs->session_id);
                $registered = (int) ($reg->registered_count ?? 0);
                $capacity = (int) $cs->total_capacity;
                if ($capacity > 0 && $registered > $capacity) {
                    $capacityWarnings[] = [
                        'course_code' => $cs->course?->code ?? 'Course',
                        'course_title' => $cs->course?->title ?? '',
                        'registered' => $registered,
                        'capacity' => $capacity,
                        'deficit' => $registered - $capacity,
                    ];
                }
            }
        }

        return [
            'venue_conflicts' => $venueConflicts,
            'invigilator_conflicts' => $invigilatorConflicts,
            'student_conflicts' => $studentConflicts,
            'capacity_warnings' => $capacityWarnings,
        ];
    }

    /**
     * Generate a human-readable, standard examination clearance pass token.
     * Format: EXM-{YEAR}-{SEMESTER}-{CLEAN_MATRIC}-{CHECKSUM}
     * Example: EXM-2026-S1-U25CS001-7F3A
     */
    public static function generatePassToken(Student $student, ?Session $session = null, ?Semester $semester = null): string
    {
        $session = $session ?? AcademicCacheService::getCurrentSession();
        $semester = $semester ?? AcademicCacheService::getCurrentSemester();

        // 1. Session / Year (e.g. "2025/2026" -> "2026" or current year)
        $year = now()->format('Y');
        if ($session && $session->name) {
            if (preg_match('/(\d{4})\s*\/\s*(\d{4})/', $session->name, $matches)) {
                $year = $matches[2];
            } elseif (preg_match('/\d{4}/', $session->name, $matches)) {
                $year = $matches[0];
            }
        }

        // 2. Semester code (e.g. S1 or S2)
        $semCode = 'S1';
        if ($semester && $semester->name) {
            if (stripos($semester->name, 'second') !== false || stripos($semester->name, '2') !== false) {
                $semCode = 'S2';
            } elseif (stripos($semester->name, 'summer') !== false || stripos($semester->name, '3') !== false) {
                $semCode = 'S3';
            }
        }

        // 3. Clean student matriculation number
        $rawMatric = $student->matriculation_number ?? $student->matric_number ?? '';
        $cleanMatric = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $rawMatric));

        if (empty($cleanMatric)) {
            $cleanMatric = 'STU' . strtoupper(substr(str_replace('-', '', $student->id), 0, 6));
        }

        // 4. 4-character cryptographic checksum
        $secretPayload = $student->id . ($session?->id ?? '') . ($semester?->id ?? '') . 'EXAM_ATTENDANCE_SECRET';
        $checksum = strtoupper(substr(hash_hmac('sha256', $secretPayload, config('app.key', 'exam-pass-secret')), 0, 4));

        return "EXM-{$year}-{$semCode}-{$cleanMatric}-{$checksum}";
    }

    /**
     * Verify candidate pass token or matric number and return candidate profile, fee clearance, and registered exam schedules.
     */
    public function verifyStudentPass(string $token, ?string $sessionId = null, ?string $semesterId = null): ?array
    {
        $token = trim($token);

        // If a full URL was passed/scanned (e.g. https://.../admin/exams/verify-pass/EXM-...), extract token
        if (str_contains($token, '/verify-pass/')) {
            $token = basename(parse_url($token, PHP_URL_PATH));
        }

        // If JSON payload was passed (from Docket QR code), extract token or matric
        if (str_starts_with($token, '{') && str_ends_with($token, '}')) {
            $decoded = json_decode($token, true);
            if (is_array($decoded)) {
                $token = $decoded['token'] ?? $decoded['matric'] ?? $token;
            }
        }

        $student = null;

        // 1. If it's a standard EXM pass token: EXM-{YEAR}-{SEM}-{MATRIC}-{CODE}
        if (str_starts_with($token, 'EXM-')) {
            $parts = explode('-', $token);
            if (count($parts) >= 4) {
                // If 5 parts: EXM, YEAR, SEM, MATRIC, CODE
                // If more parts (in case matric had hyphens): extract candidate matric segment
                $candidateMatric = (count($parts) === 5) ? $parts[3] : implode('', array_slice($parts, 3, -1));

                $student = Student::whereRaw("REPLACE(REPLACE(REPLACE(matriculation_number, '/', ''), '-', ''), ' ', '') = ?", [$candidateMatric])
                    ->orWhere('matriculation_number', $candidateMatric)
                    ->orWhere('id', 'like', "{$candidateMatric}%")
                    ->with(['user', 'department', 'programme'])
                    ->first();
            }
        }

        // 2. Direct exact or sanitized match first (avoids slow unindexed LIKE scans on QR/matric scans)
        if (! $student) {
            $cleanToken = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $token));

            $student = Student::where('matriculation_number', $token)
                ->orWhere('id', $token)
                ->when($cleanToken, fn ($q) => $q->orWhereRaw("REPLACE(REPLACE(REPLACE(matriculation_number, '/', ''), '-', ''), ' ', '') = ?", [$cleanToken]))
                ->with(['user', 'department', 'programme'])
                ->first();

            if (! $student && strlen($token) >= 3) {
                $student = Student::where('matriculation_number', 'like', "%{$token}%")
                    ->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$token}%"))
                    ->with(['user', 'department', 'programme'])
                    ->first();
            }
        }

        if (! $student) {
            return null;
        }

        $stream = $student->isPostgraduate() ? 'PG' : 'UG';
        $session = $sessionId
            ? Session::find($sessionId)
            : (AcademicCacheService::getCurrentSessionForStream($stream, 'semester') ?? $student->resolveCurrentSession() ?? AcademicCacheService::getCurrentSession());

        $semester = $semesterId
            ? Semester::find($semesterId)
            : ($session ? Semester::where('session_id', $session->id)->where('is_current', true)->first() : null)
                ?? AcademicCacheService::getCurrentSemester();

        // Fetch student registered course registrations with course details
        $registrations = CourseRegistration::with('course')
            ->where('student_id', $student->id)
            ->when($session, fn ($q) => $q->where('session_id', $session->id))
            ->when($semester, fn ($q) => $q->where('semester_id', $semester->id))
            ->get();

        $registeredCourseIds = $registrations->pluck('course_id');

        // Fetch exam schedules with attendance logs for this candidate
        $schedules = ExamSchedule::with(['course', 'department', 'attendances' => function ($q) use ($student) {
            $q->where('student_id', $student->id);
        }])
            ->whereIn('course_id', $registeredCourseIds)
            ->when($session, fn ($q) => $q->where('session_id', $session->id))
            ->when($semester, fn ($q) => $q->where('semester_id', $semester->id))
            ->orderBy('exam_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        // Fee clearance check (read-only: expired 0-paid non-school-fee invoices are ignored without mutating DB)
        $isSecondSem = $semester?->requiresFullFeeClearance() ?? false;
        $isSummerSession = $session?->type === 'summer';
        $isSummerSemester = ($semester?->getSemesterCode() === '3') || $isSummerSession;

        if ($isSummerSession) {
            $pendingInvoices = Invoice::where('user_id', $student->user_id)
                ->whereNotIn('status', ['paid', 'cancelled'])
                ->where(function ($q) {
                    $q->whereIn('type', ['school_fee', 'summer_fee'])
                        ->orWhere('paid_amount', '>', 0)
                        ->orWhereNull('due_date')
                        ->orWhere('due_date', '>=', now());
                })
                ->count();

            $hasSummerFeePaid = Invoice::where('user_id', $student->user_id)
                ->where('type', 'summer_fee')
                ->when($session, fn ($q) => $q->where('session_id', $session->id))
                ->where('status', 'paid')
                ->exists();

            $isFeeCleared = ($pendingInvoices === 0 && $hasSummerFeePaid);
        } elseif ($isSecondSem) {
            $pendingInvoices = Invoice::where('user_id', $student->user_id)
                ->whereNotIn('status', ['paid', 'cancelled'])
                ->where(function ($q) {
                    $q->whereIn('type', ['school_fee', 'summer_fee'])
                        ->orWhere('paid_amount', '>', 0)
                        ->orWhereNull('due_date')
                        ->orWhere('due_date', '>=', now());
                })
                ->count();

            $hasSchoolFeePaid = Invoice::where('user_id', $student->user_id)
                ->where('type', 'school_fee')
                ->when($session, fn ($q) => $q->where('session_id', $session->id))
                ->where('status', 'paid')
                ->exists();

            $hasSummerFeeClearance = ! $isSummerSemester || Invoice::where('user_id', $student->user_id)
                ->where('type', 'summer_fee')
                ->when($session, fn ($q) => $q->where('session_id', $session->id))
                ->where('status', 'paid')
                ->exists();

            $isFeeCleared = ($pendingInvoices === 0 && $hasSchoolFeePaid && $hasSummerFeeClearance);
        } else {
            $pendingInvoices = Invoice::where('user_id', $student->user_id)
                ->whereNotIn('status', ['paid', 'partial', 'cancelled'])
                ->where('paid_amount', '<=', 0)
                ->where(function ($q) {
                    $q->whereNull('due_date')->orWhere('due_date', '>=', now());
                })
                ->count();

            $hasSchoolFeeCleared = Invoice::where('user_id', $student->user_id)
                ->where('type', 'school_fee')
                ->when($session, fn ($q) => $q->where('session_id', $session->id))
                ->whereIn('status', ['paid', 'partial'])
                ->exists();

            $isFeeCleared = ($pendingInvoices === 0 && $hasSchoolFeeCleared);
        }

        // Informational lecture attendance check (non-blocking during active exams)
        $attendanceEnforced = filter_var(\App\Models\SystemSetting::get('enforce_attendance_for_exam_docket', false), FILTER_VALIDATE_BOOLEAN);
        $minAttendancePct = (int) \App\Models\SystemSetting::get('attendance_exam_docket_min_percentage', 75);
        $attendanceSummary = $this->computeInformationalAttendance($student, $registeredCourseIds, $session, $semester);

        $isCleared = ($isFeeCleared && $registeredCourseIds->count() > 0);

        return [
            'student' => [
                'id' => $student->id,
                'name' => $student->user?->name ?? 'Candidate',
                'matric_number' => $student->matriculation_number ?? $student->matric_number ?? 'N/A',
                'academic_stream' => $stream,
                'department' => $student->department?->name ?? $student->academicDepartment?->name ?? 'N/A',
                'programme' => $student->programme?->name ?? $student->program?->name ?? 'N/A',
                'level' => $student->current_level ?? '100',
                'passport_photo' => $student->passport_photo_path ? asset('storage/' . $student->passport_photo_path) : null,
            ],
            'is_cleared' => $isCleared,
            'is_fee_cleared' => $isFeeCleared,
            'pending_invoices' => $pendingInvoices,
            'attendance_enforced' => $attendanceEnforced,
            'attendance_min_percentage' => $minAttendancePct,
            'attendance_percentage' => $attendanceSummary['percentage'],
            'attendance_cleared' => $attendanceSummary['percentage'] === null || $attendanceSummary['percentage'] >= $minAttendancePct,
            'schedules' => $schedules,
            'registered_course_ids' => $registeredCourseIds->toArray(),
            'registered_courses' => $registrations->map(fn ($r) => [
                'id' => $r->course_id,
                'code' => $r->course?->code,
                'title' => $r->course?->title,
                'units' => $r->course?->units,
            ])->values()->toArray(),
            'token' => $token,
        ];
    }

    /**
     * Record candidate exam attendance with strict course registration validation.
     */
    public function recordAttendance(string $scheduleId, string $studentId, ?string $status = 'present', ?string $notes = null): ExamAttendance
    {
        $schedule = ExamSchedule::with('course')->findOrFail($scheduleId);

        // Strict Validation: Ensure candidate is registered for this course
        $isRegistered = CourseRegistration::where('student_id', $studentId)
            ->where('course_id', $schedule->course_id)
            ->where('session_id', $schedule->session_id)
            ->exists();

        if (! $isRegistered) {
            throw new \InvalidArgumentException("Candidate is NOT registered for course {$schedule->course?->code}!");
        }

        // Cross-Hall Check: Check if candidate already marked present in another venue for the same course
        $existingAttendance = ExamAttendance::whereHas('schedule', function ($q) use ($schedule) {
                $q->where('course_id', $schedule->course_id)
                  ->where('session_id', $schedule->session_id)
                  ->whereDate('exam_date', $schedule->exam_date);
            })
            ->where('student_id', $studentId)
            ->where('exam_schedule_id', '!=', $scheduleId)
            ->with('schedule')
            ->first();

        if ($existingAttendance) {
            $prevVenue = $existingAttendance->schedule?->venue ?? 'another venue';
            $prevTime = $existingAttendance->verified_at ? $existingAttendance->verified_at->format('H:i') : '';
            $notes = ($notes ? $notes . ' | ' : '') . "Note: Previously verified at {$prevVenue} ({$prevTime})";
        }

        return ExamAttendance::updateOrCreate(
            [
                'exam_schedule_id' => $scheduleId,
                'student_id' => $studentId,
            ],
            [
                'verified_by' => auth()->id(),
                'verified_at' => now(),
                'status' => $status ?? 'present',
                'notes' => $notes ?? null,
            ]
        );
    }

    /**
     * Create exam schedules across one or more courses and comma-separated venues.
     */
    public function createSchedules(array $validated, array $courseIds, ?string $createdBy): int
    {
        $validated['exam_type'] = $validated['exam_type'] ?? 'final';
        $venues = array_filter(array_map('trim', explode(',', (string) $validated['venue'])));

        $createdCount = 0;
        foreach ($courseIds as $cId) {
            foreach ($venues as $v) {
                $item = $validated;
                unset($item['course_ids']);
                $item['course_id'] = $cId;
                $item['venue'] = $v;
                $item['reference_id'] = 'EXM-' . strtoupper(substr(uniqid(), -6));
                $item['created_by'] = $createdBy;
                ExamSchedule::create($item);
                $createdCount++;
            }
        }

        return $createdCount;
    }

    /**
     * Generate an Examination Docket / Exam Card PDF for a student.
     *
     * @return array{pdf?: \Barryvdh\DomPDF\PDF, filename?: string, error?: string, status?: int}
     */
    public static function generateExamCardPdf(
        Student $student,
        ?string $sessionId = null,
        ?string $semesterId = null,
        bool $enforceStudentLocks = true
    ): array {
        $student->loadMissing(['user', 'department.faculty', 'program']);

        if ($enforceStudentLocks) {
            $examCardEnabled = filter_var(\App\Models\SystemSetting::get('enable_exam_card_download', true), FILTER_VALIDATE_BOOLEAN);
            if (! $examCardEnabled) {
                return ['error' => 'Exam card downloading is currently disabled by the administration.', 'status' => 403];
            }
        }

        if ($semesterId) {
            $semester = Semester::findOrFail($semesterId);
            $session = $semester->session;
        } else {
            $session = $sessionId
                ? Session::findOrFail($sessionId)
                : ($student->resolveCurrentSession() ?? Session::where('is_current', true)->firstOrFail());
            $semester = Semester::where('session_id', $session->id)->where('is_current', true)->first()
                ?? Semester::where('session_id', $session->id)->firstOrFail();
        }

        $registrations = CourseRegistration::where('student_id', $student->id)
            ->where('session_id', $session->id)
            ->where('semester_id', $semester->id)
            ->with('course')
            ->get();

        if ($registrations->isEmpty()) {
            return [
                'error' => "No registered courses found for {$semester->name} semester, {$session->name} session.",
                'status' => 404,
            ];
        }

        if ($enforceStudentLocks) {
            $activeExam = \App\Models\Exam::where('session_id', $session->id)
                ->where('semester_id', $semester->id)
                ->latest()
                ->first();

            $globalPublished = filter_var(\App\Models\SystemSetting::get('publish_exam_timetable', false), FILTER_VALIDATE_BOOLEAN);
            $hasSchedulesForSemester = ExamSchedule::where('session_id', $session->id)
                ->where('semester_id', $semester->id)
                ->exists();

            if (! ($activeExam && $activeExam->is_published) && ! ($globalPublished && $hasSchedulesForSemester)) {
                return [
                    'error' => "No published examination exercise found for {$semester->name} semester, {$session->name} session.",
                    'status' => 403,
                ];
            }

            if ($activeExam && ! $activeExam->docket_printing_enabled) {
                return [
                    'error' => 'Exam card downloading is currently disabled for this examination exercise.',
                    'status' => 403,
                ];
            }

            $currentSemester = Semester::current();
            $isSecondSemActive = $currentSemester?->requiresFullFeeClearance() ?? false;
            $isSecondSemRequested = $semester->requiresFullFeeClearance();

            if ($isSecondSemActive || $isSecondSemRequested) {
                $hasSchoolFeePaid = Invoice::where('user_id', $student->user_id)
                    ->where('type', 'school_fee')
                    ->where('session_id', $session->id)
                    ->where('status', 'paid')
                    ->exists();

                $pendingInvoicesCount = Invoice::where('user_id', $student->user_id)
                    ->where('status', '!=', 'paid')
                    ->count();

                if (! $hasSchoolFeePaid || $pendingInvoicesCount > 0) {
                    return [
                        'error' => 'Second Semester Exam Card is only available after full payment of all pending fees, including school fees and hostel fees. Please clear your outstanding balance.',
                        'status' => 403,
                    ];
                }
            }

            $globalAttendance = filter_var(\App\Models\SystemSetting::get('enforce_attendance_for_exam_docket', false), FILTER_VALIDATE_BOOLEAN);
            $examAttendance = (bool) ($activeExam?->enforce_attendance_clearance ?? false);

            if ($globalAttendance || $examAttendance) {
                $minPct = $examAttendance
                    ? (float) ($activeExam->min_attendance_percentage ?? 75)
                    : (float) \App\Models\SystemSetting::get('attendance_exam_docket_min_percentage', 75);

                $attStats = \App\Models\StudentCourseAttendance::where('student_id', $student->id)
                    ->where('session_id', $session->id)
                    ->whereIn('course_id', $registrations->pluck('course_id'))
                    ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as attended")
                    ->first();

                $totalLectures = (int) ($attStats->total ?? 0);
                $attendedLectures = (int) ($attStats->attended ?? 0);

                if ($totalLectures > 0) {
                    $rate = round(($attendedLectures / $totalLectures) * 100, 1);
                    if ($rate < $minPct) {
                        return [
                            'error' => "Your lecture attendance ({$rate}%) is below the required {$minPct}% minimum for exam card clearance.",
                            'status' => 403,
                        ];
                    }
                }
            }
        }

        $globalPublished = filter_var(\App\Models\SystemSetting::get('publish_exam_timetable', false), FILTER_VALIDATE_BOOLEAN);
        $hasPublishedExercise = \App\Models\Exam::where('is_published', true)->exists();
        $isExamPublished = $globalPublished || $hasPublishedExercise;
        $registeredCourseIds = $registrations->pluck('course_id');
        $examSchedules = collect([]);

        if ($isExamPublished) {
            $examSchedules = ExamSchedule::whereIn('course_id', $registeredCourseIds)
                ->where('session_id', $session->id)
                ->get()
                ->keyBy('course_id');
        }

        $verificationToken = static::generatePassToken($student, $session, $semester);
        $qrCodeUrl = static::generateLocalQrDataUri($verificationToken, 150);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('documents.exam_card', [
            'student' => $student,
            'registrations' => $registrations,
            'examSchedules' => $examSchedules,
            'isExamPublished' => $isExamPublished,
            'session' => $session,
            'semester' => $semester,
            'verificationToken' => $verificationToken,
            'qrCodeUrl' => $qrCodeUrl,
        ])->setOptions([
            'defaultFont' => 'DejaVu Sans',
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => true,
            'isFontSubsettingEnabled' => true,
        ]);

        $safeMatric = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) ($student->matriculation_number ?? $student->id));

        return [
            'pdf' => $pdf,
            'filename' => "Exam_Docket_{$safeMatric}_{$semester->name}.pdf",
        ];
    }

    /**
     * Generate a local SVG QR code data URI with zero external HTTP calls.
     */
    public static function generateLocalQrDataUri(string $payload, int $size = 150): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size, 1),
            new SvgImageBackEnd()
        );
        $svg = (new Writer($renderer))->writeString($payload);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Compute informational lecture attendance percentage for a student across registered courses.
     */
    protected function computeInformationalAttendance(Student $student, $registeredCourseIds, ?Session $session, ?Semester $semester): array
    {
        if (! class_exists(\App\Models\AttendanceRecord::class) || $registeredCourseIds->isEmpty()) {
            return ['percentage' => null];
        }

        $records = \App\Models\AttendanceRecord::where('student_id', $student->id)
            ->whereHas('session', function ($q) use ($registeredCourseIds, $session, $semester) {
                $q->whereIn('course_id', $registeredCourseIds)
                    ->when($session, fn ($sq) => $sq->where('session_id', $session->id))
                    ->when($semester, fn ($sq) => $sq->where('semester_id', $semester->id));
            })
            ->get(['status']);

        if ($records->isEmpty()) {
            return ['percentage' => null];
        }

        $presentCount = $records->whereIn('status', ['present', 'late', 'excused'])->count();

        return [
            'percentage' => (int) round(($presentCount / $records->count()) * 100),
        ];
    }
}
