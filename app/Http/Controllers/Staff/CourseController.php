<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Imports\CourseAttendanceImport;
use App\Models\Course;
use App\Models\CourseAllocation;
use App\Models\CourseLectureSession;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Programme;
use App\Models\Session;
use App\Models\StudentCourseAttendance;
use App\Models\VirtualClassAttendance;
use App\Services\GoogleMeetService;
use App\Jobs\SyncGoogleMeetAttendanceJob;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class CourseController extends Controller
{
    /**
     * Authorize user access to view/manage this course.
     * Allowed:
     * - Admins / Super Admins / users with 'manage_courses' permission
     * - Deans / users with 'view_faculty_courses' (if course is in dean's faculty)
     * - HODs / users with 'manage_department_courses' or 'view_department_courses' (if course is in HOD's department)
     * - Allocated lecturers teaching the course
     */
    protected function authorizeCourseAccess(Course $course, $user): void
    {
        if ($user->hasRole(['admin', 'super_admin'])) {
            return;
        }

        $staff = $user->staff;

        // Check HOD / Department course management
        if ($staff && ($user->hasRole('hod') || $user->can('manage_department_courses') || $user->can('view_department_courses'))) {
            if ($course->department_id === $staff->department_id) {
                return;
            }
        }

        // Check Dean / Faculty course management
        if ($staff && ($user->hasRole('dean') || $user->can('view_faculty_courses'))) {
            $facultyId = $staff->department?->faculty_id;
            if ($facultyId && $course->department?->faculty_id === $facultyId) {
                return;
            }
        }

        // General course managers (Academic Director, etc.) who are not scoped HODs or Deans
        if ($user->can('manage_courses') && !$user->hasRole('hod') && !$user->hasRole('dean')) {
            return;
        }

        // Check Lecturer allocation
        $isAllocated = CourseAllocation::where('course_id', $course->id)
            ->whereHas('staff', fn($q) => $q->where('user_id', $user->id))
            ->exists();

        if ($isAllocated) {
            return;
        }

        abort(403, 'You are not assigned or authorized to view this course.');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $currentSession = Session::current() ?? Session::latest()->first();

        $filters = $request->only(['session_id', 'search', 'scope', 'department_id']);
        $sessionId = $filters['session_id'] ?? $currentSession?->id;
        if ($sessionId === 'all') {
            $sessionId = null;
        }

        $isSuperOrAdmin = $user->hasRole(['admin', 'super_admin']);
        $isDean = !$isSuperOrAdmin && ($user->hasRole('dean') || $user->can('view_faculty_courses'));
        $isHod = !$isSuperOrAdmin && !$isDean && ($user->hasRole('hod') || $user->can('manage_department_courses') || $user->can('view_department_courses'));
        $isAdmin = $isSuperOrAdmin || (!$isDean && !$isHod && $user->can('manage_courses'));

        $staff = $user->staff;
        $facultyId = $staff?->department?->faculty_id;
        $departmentId = $staff?->department_id;

        $canViewOtherCourses = $isAdmin || $isDean || $isHod;

        // Default to the user's allocated courses when they have allocations (or lack elevated permissions)
        $hasAllocations = CourseAllocation::whereHas('staff', fn($q) => $q->where('user_id', $user->id))->exists();
        $scope = $filters['scope'] ?? ($hasAllocations || !$canViewOtherCourses ? 'assigned' : 'managed');
        if (!$canViewOtherCourses) {
            $scope = 'assigned';
        }

        $scopeTitle = 'My Allocated Courses';
        if ($scope === 'all' || $scope === 'managed') {
            if ($isAdmin) {
                $scopeTitle = 'All University Courses';
            } elseif ($isDean) {
                $scopeTitle = ($staff?->department?->faculty?->name ?? 'Faculty') . ' Courses';
            } elseif ($isHod) {
                $scopeTitle = ($staff?->department?->name ?? 'Department') . ' Courses';
            }
        }

        // Build courses query based on jurisdiction
        $coursesQuery = Course::query();

        if ($scope === 'assigned') {
            // Courses allocated directly to this staff member
            $coursesQuery->whereHas('allocations', function ($q) use ($user, $sessionId) {
                $q->whereHas('staff', fn($sq) => $sq->where('user_id', $user->id))
                  ->when($sessionId, fn($sq) => $sq->where('session_id', $sessionId));
            });
        } elseif ($isAdmin) {
            // Admin can view all courses, optionally filtered by department
            if (!empty($filters['department_id']) && $filters['department_id'] !== 'all') {
                $coursesQuery->where('department_id', $filters['department_id']);
            }
        } elseif ($isDean && $facultyId) {
            // Dean: courses within faculty
            $coursesQuery->whereHas('department', fn($q) => $q->where('faculty_id', $facultyId));
            if (!empty($filters['department_id']) && $filters['department_id'] !== 'all') {
                $coursesQuery->where('department_id', $filters['department_id']);
            }
        } elseif ($isHod && $departmentId) {
            // HOD: courses within department
            $coursesQuery->where('department_id', $departmentId);
        } else {
            // Fallback for regular lecturer
            $coursesQuery->whereHas('allocations', function ($q) use ($user, $sessionId) {
                $q->whereHas('staff', fn($sq) => $sq->where('user_id', $user->id))
                  ->when($sessionId, fn($sq) => $sq->where('session_id', $sessionId));
            });
        }

        // Apply search filter
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $coursesQuery->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('title', 'like', "%{$search}%");
            });
        }

        // Eager load relationships & registration count for selected session
        $courses = $coursesQuery
            ->with([
                'department:id,name,code',
                'department.faculty:id,name',
                'allocations' => function ($q) use ($sessionId) {
                    $q->when($sessionId, fn($sq) => $sq->where('session_id', $sessionId))
                      ->with('staff.user:id,name,email');
                }
            ])
            ->withCount(['registrations' => function ($q) use ($sessionId) {
                $q->when($sessionId, fn($sq) => $sq->where('session_id', $sessionId));
            }])
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();

        // Department list for admin/dean filter dropdown
        $departments = $isAdmin
            ? Department::where('is_academic', true)->orderBy('name')->get(['id', 'name'])
            : ($isDean && $facultyId ? Department::where('faculty_id', $facultyId)->orderBy('name')->get(['id', 'name']) : collect());

        return Inertia::render('Staff/Course/Index', [
            'courses' => $courses,
            'sessions' => Session::orderBy('start_date', 'desc')->get(['id', 'name']),
            'filters' => $filters,
            'currentSessionId' => $currentSession?->id,
            'userRole' => [
                'isAdmin' => $isAdmin,
                'isDean' => $isDean,
                'isHod' => $isHod,
                'canViewOtherCourses' => $canViewOtherCourses,
                'hasAllocations' => $hasAllocations,
                'scope' => $scope,
                'scopeTitle' => $scopeTitle,
            ],
            'departments' => $departments,
        ]);
    }

    public function show(Course $course)
    {
        $user = auth()->user();
        $currentSession = Session::current() ?? Session::latest()->first();

        // 1. Role-aware authorization (Admin, Dean, HOD, Allocated Lecturer)
        $this->authorizeCourseAccess($course, $user);

        // 2. Fetch Registered Students with Department, Programme, and RegisteredBy eager-loaded
        $registrations = CourseRegistration::where('course_id', $course->id)
            ->when($currentSession, fn($q) => $q->where('session_id', $currentSession->id))
            ->with([
                'student.user:id,name,email',
                'student:id,user_id,matriculation_number,department_id,program_id,current_level',
                'student.department:id,name',
                'student.program:id,name',
                'registeredBy:id,name,email',
            ])
            ->latest()
            ->get();

        $students = $registrations->map(fn($reg) => [
            'id' => $reg->id,
            'student_id' => $reg->student?->id,
            'student_name' => $reg->student?->user?->name ?? 'Unknown',
            'matriculation_number' => $reg->student?->matriculation_number ?? 'N/A',
            'email' => $reg->student?->user?->email ?? 'N/A',
            'department_id' => $reg->student?->department_id,
            'department' => $reg->student?->department?->name ?? 'Unassigned',
            'program_id' => $reg->student?->program_id,
            'program' => $reg->student?->program?->name ?? 'Unassigned',
            'level' => $reg->student?->current_level ?? 'N/A',
            'registered_at' => $reg->created_at ? $reg->created_at->format('M d, Y') : 'N/A',
            'registered_by_id' => $reg->registered_by,
            'registered_by_name' => $reg->registeredBy?->name,
            'registration_source' => $reg->registration_source ?? 'student',
            'is_self_registered' => $reg->isSelfRegistered(),
        ]);

        // Aggregate unique departments, programs, and levels for fast client-side filtering
        $departments = $students
            ->filter(fn($s) => !empty($s['department_id']))
            ->groupBy('department_id')
            ->map(fn($items, $deptId) => [
                'id' => (string) $deptId,
                'name' => $items->first()['department'],
                'count' => $items->count(),
            ])
            ->sortBy('name')
            ->values();

        $programs = $students
            ->filter(fn($s) => !empty($s['program_id']))
            ->groupBy('program_id')
            ->map(fn($items, $progId) => [
                'id' => (string) $progId,
                'name' => $items->first()['program'],
                'count' => $items->count(),
            ])
            ->sortBy('name')
            ->values();

        $levels = $students
            ->pluck('level')
            ->filter(fn($lvl) => !empty($lvl) && $lvl !== 'N/A')
            ->unique()
            ->sort()
            ->values();

        // 3. Fetch Recorded Attendance History for this Course with Lecture Session details
        $attendanceHistory = [];
        if ($currentSession) {
            $lectureSessions = CourseLectureSession::where('course_id', $course->id)
                ->where('session_id', $currentSession->id)
                ->orderBy('lecture_date', 'desc')
                ->get()
                ->keyBy(fn($s) => $s->lecture_date instanceof \Carbon\CarbonInterface ? $s->lecture_date->format('Y-m-d') : substr((string)$s->lecture_date, 0, 10));

            $attendanceStats = StudentCourseAttendance::where('course_id', $course->id)
                ->where('session_id', $currentSession->id)
                ->select('attendance_date')
                ->selectRaw('count(*) as total_records')
                ->selectRaw("sum(case when status = 'present' then 1 else 0 end) as present_count")
                ->selectRaw("sum(case when status = 'absent' then 1 else 0 end) as absent_count")
                ->groupBy('attendance_date')
                ->orderBy('attendance_date', 'desc')
                ->get();

            $allDates = $attendanceStats->pluck('attendance_date')
                ->map(fn($d) => $d instanceof \Carbon\CarbonInterface ? $d->format('Y-m-d') : substr((string)$d, 0, 10))
                ->merge($lectureSessions->keys())
                ->unique()
                ->sortDesc()
                ->values();

            $attendanceHistory = $allDates->map(function ($dateStr) use ($attendanceStats, $lectureSessions) {
                $stat = $attendanceStats->first(fn($s) => ($s->attendance_date instanceof \Carbon\CarbonInterface ? $s->attendance_date->format('Y-m-d') : substr((string)$s->attendance_date, 0, 10)) === $dateStr);
                $session = $lectureSessions->get($dateStr);
                $totalRecords = (int) ($stat?->total_records ?? 0);
                $presentCount = (int) ($stat?->present_count ?? 0);
                $absentCount = (int) ($stat?->absent_count ?? 0);
                $dateObj = \Carbon\Carbon::parse($dateStr);

                return [
                    'id' => $session?->id,
                    'date' => $dateStr,
                    'formatted_date' => $dateObj->format('M d, Y'),
                    'total_records' => $totalRecords,
                    'present_count' => $presentCount,
                    'absent_count' => $absentCount,
                    'attendance_rate' => $totalRecords > 0 ? round(($presentCount / $totalRecords) * 100, 1) : 0,
                    'department_ids' => $session?->department_ids,
                    'department_names' => $session?->department_names ?? [],
                    'is_all_departments' => empty($session?->department_ids),
                    'notes' => $session?->notes,
                ];
            })->values();
        }

        // 4. Fetch Virtual Classes (Google Meet) for this Course
        $virtualClasses = [];
        if ($currentSession) {
            $virtualClasses = CourseLectureSession::where('course_id', $course->id)
                ->where('session_id', $currentSession->id)
                ->where('is_virtual', true)
                ->withCount('virtualAttendances')
                ->orderBy('lecture_date', 'desc')
                ->orderBy('start_time', 'desc')
                ->get()
                ->map(fn ($vs) => [
                    'id' => $vs->id,
                    'topic' => $vs->topic ?: $course->title,
                    'lecture_date' => $vs->lecture_date instanceof \Carbon\CarbonInterface ? $vs->lecture_date->format('Y-m-d') : substr((string) $vs->lecture_date, 0, 10),
                    'formatted_date' => $vs->lecture_date ? \Carbon\Carbon::parse($vs->lecture_date)->format('M d, Y') : '—',
                    'start_time' => $vs->start_time,
                    'end_time' => $vs->end_time,
                    'meeting_url' => $vs->meeting_url,
                    'meet_space_name' => $vs->meet_space_name,
                    'department_names' => $vs->department_names ?? [],
                    'is_all_departments' => empty($vs->department_ids),
                    'attendees_count' => $vs->virtual_attendances_count,
                    'attendance_synced_at' => $vs->attendance_synced_at?->diffForHumans(),
                    'is_live' => $vs->isLiveNow(),
                ])
                ->values();
        }

        return Inertia::render('Staff/Course/Show', [
            'course' => $course->only(['id', 'code', 'title', 'units']),
            'session' => $currentSession ? $currentSession->only(['id', 'name']) : ['id' => '', 'name' => 'Current Session'],
            'students' => $students,
            'departments' => $departments,
            'programs' => $programs,
            'levels' => $levels,
            'attendanceHistory' => $attendanceHistory,
            'virtualClasses' => $virtualClasses,
            'googleMeetConnected' => app(GoogleMeetService::class)->isConnected(),
            'importSummary' => fn () => session('import_summary'),
            'attendanceSummary' => fn () => session('attendance_summary'),
            'canUploadStudents' => $this->canUploadCourseStudents($user),
        ]);
    }

    protected function canUploadCourseStudents($user): bool
    {
        return $user->can('manage_student_registrations') || $user->hasRole(['admin', 'super_admin']);
    }

    public function uploadStudents(Request $request, Course $course)
    {
        $user = auth()->user();
        if (! $this->canUploadCourseStudents($user)) {
            abort(403, 'Unauthorized to upload students to this course.');
        }

        $this->authorizeCourseAccess($course, $user);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
            'skip_existing' => 'nullable|boolean',
        ], [
            'file.mimes' => 'The file must be a spreadsheet or CSV file (.xlsx, .xls, .csv).',
        ]);

        $session = Session::current() ?? Session::latest()->first();
        if (! $session) {
            return back()->with('error', 'Active academic session not found.');
        }

        $skipExisting = $request->boolean('skip_existing', true);

        try {
            $import = new \App\Imports\CourseStudentImport($course, $session, null, $skipExisting, $user->id);
            \Maatwebsite\Excel\Facades\Excel::import($import, $request->file('file'));

            $stats = $import->getStats();
            $msg = "Import completed: {$stats['enrolled']} student(s) enrolled.";
            if ($stats['skipped'] > 0) {
                $msg .= " {$stats['skipped']} skipped.";
            }

            return back()
                ->with('import_summary', $stats)
                ->with('success', $msg);
        } catch (\Exception $e) {
            return back()->with('error', 'Error during upload: ' . $e->getMessage());
        }
    }

    public function downloadStudentTemplate(Course $course)
    {
        $user = auth()->user();
        if (! $this->canUploadCourseStudents($user)) {
            abort(403, 'Unauthorized to download student upload template.');
        }

        $this->authorizeCourseAccess($course, $user);

        $headers = ['matriculation_number', 'student_name'];

        $callback = function () use ($headers) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headers);
            fputcsv($file, ['MAT/2026/001', 'John Doe']);
            fputcsv($file, ['MAT/2026/002', 'Jane Smith']);
            fclose($file);
        };

        $fileName = "student_upload_template_{$course->code}.csv";

        return response()->stream($callback, 200, [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename={$fileName}",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ]);
    }

    public function exportStudents(Request $request, Course $course)
    {
        $user = auth()->user();
        $this->authorizeCourseAccess($course, $user);

        $currentSession = Session::current() ?? Session::latest()->first();
        $query = CourseRegistration::where('course_id', $course->id)
            ->when($currentSession, fn($q) => $q->where('session_id', $currentSession->id))
            ->with(['student.user', 'student.department', 'student.program', 'registeredBy'])
            ->latest();

        if ($request->filled('department_id') && $request->department_id !== 'all') {
            $query->whereHas('student', fn($sq) => $sq->where('department_id', $request->department_id));
        }
        if ($request->filled('program_id') && $request->program_id !== 'all') {
            $query->whereHas('student', fn($sq) => $sq->where('program_id', $request->program_id));
        }
        if ($request->filled('level') && $request->level !== 'all') {
            $query->whereHas('student', fn($sq) => $sq->where('current_level', $request->level));
        }

        $registrations = $query->get();

        $headers = ['Matric Number', 'Student Name', 'Email', 'Department', 'Programme', 'Level', 'Registered On', 'Registration Source', 'Registered By'];

        $callback = function () use ($headers, $registrations) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headers);
            foreach ($registrations as $reg) {
                $sourceLabel = match($reg->registration_source) {
                    'admin' => 'Admin Override',
                    'import' => 'Bulk Import',
                    default => 'Student Self-Service',
                };
                $registeredByName = $reg->registeredBy?->name ?? ($reg->registration_source === 'student' ? ($reg->student?->user?->name ?? 'Student') : 'System');

                fputcsv($file, [
                    $reg->student?->matriculation_number ?? 'N/A',
                    $reg->student?->user?->name ?? 'Unknown',
                    $reg->student?->user?->email ?? 'N/A',
                    $reg->student?->department?->name ?? 'N/A',
                    $reg->student?->program?->name ?? 'N/A',
                    $reg->student?->current_level ?? 'N/A',
                    $reg->created_at ? $reg->created_at->format('Y-m-d') : 'N/A',
                    $sourceLabel,
                    $registeredByName,
                ]);
            }
            fclose($file);
        };

        $fileName = "students_{$course->code}_" . now()->format('Y_m_d') . ".csv";

        return response()->stream($callback, 200, [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename={$fileName}",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ]);
    }

    /**
     * Download pre-populated CSV template with registered students for this course.
     * Optionally filtered by department cohort.
     */
    public function downloadAttendanceTemplate(Request $request, Course $course)
    {
        $user = auth()->user();
        $this->authorizeCourseAccess($course, $user);

        $currentSession = Session::current() ?? Session::latest()->first();

        $deptParam = $request->input('department_ids');
        $deptIds = [];
        if (is_array($deptParam)) {
            $deptIds = array_filter($deptParam);
        } elseif (is_string($deptParam) && trim($deptParam) !== '') {
            $deptIds = array_filter(explode(',', $deptParam));
        }

        $query = CourseRegistration::where('course_id', $course->id)
            ->when($currentSession, fn($q) => $q->where('session_id', $currentSession->id))
            ->with(['student.user', 'student.department']);

        if (!empty($deptIds)) {
            $query->whereHas('student', fn($sq) => $sq->whereIn('department_id', $deptIds));
        }

        $registrations = $query->get();

        $headers = ['matriculation_number', 'student_name', 'department', 'status'];

        $callback = function () use ($headers, $registrations) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headers);

            if ($registrations->isEmpty()) {
                // Example rows if no students registered yet
                fputcsv($file, ['MAT/2026/001', 'Sample Student 1', 'Computer Science', 'Present']);
                fputcsv($file, ['MAT/2026/002', 'Sample Student 2', 'Software Engineering', 'Absent']);
            } else {
                foreach ($registrations as $reg) {
                    fputcsv($file, [
                        $reg->student?->matriculation_number ?? 'N/A',
                        $reg->student?->user?->name ?? 'Unknown',
                        $reg->student?->department?->name ?? 'N/A',
                        'Present',
                    ]);
                }
            }
            fclose($file);
        };

        $fileName = "attendance_template_{$course->code}_" . now()->format('Y_m_d') . ".csv";

        return response()->stream($callback, 200, [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename={$fileName}",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ]);
    }

    /**
     * Upload Excel/CSV attendance sheet for a specific lecture date with optional department cohort targeting.
     */
    public function uploadAttendance(Request $request, Course $course)
    {
        $user = auth()->user();
        $this->authorizeCourseAccess($course, $user);

        $request->validate([
            'attendance_date' => 'required|date',
            'department_ids' => 'nullable|array',
            'department_ids.*' => 'string|exists:departments,id',
            'notes' => 'nullable|string|max:255',
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
        ], [
            'file.mimes' => 'The file must be a spreadsheet or CSV file (.xlsx, .xls, .csv).',
        ]);

        $session = Session::current() ?? Session::latest()->first();
        if (!$session) {
            return back()->with('error', 'Active academic session not found.');
        }

        $deptIds = $request->input('department_ids');
        $deptIds = is_array($deptIds) ? array_values(array_filter($deptIds)) : null;
        if (empty($deptIds)) {
            $deptIds = null;
        }

        $deptNames = null;
        if ($deptIds) {
            $deptNames = Department::whereIn('id', $deptIds)->pluck('name')->toArray();
        }

        // Create or update CourseLectureSession
        $lectureSession = CourseLectureSession::updateOrCreate(
            [
                'course_id' => $course->id,
                'session_id' => $session->id,
                'lecture_date' => $request->input('attendance_date'),
            ],
            [
                'department_ids' => $deptIds,
                'department_names' => $deptNames,
                'notes' => $request->input('notes'),
                'recorded_by' => $user->id,
            ]
        );

        try {
            $import = new CourseAttendanceImport(
                $course,
                $session,
                $request->input('attendance_date'),
                $user->id,
                $lectureSession->id
            );
            Excel::import($import, $request->file('file'));

            $stats = $import->getStats();
            $deptText = $deptNames ? ' (' . implode(', ', $deptNames) . ')' : ' (All Enrolled Departments)';
            $msg = "Attendance for {$request->input('attendance_date')}{$deptText} recorded: {$stats['processed']} student(s) logged ({$stats['present']} Present, {$stats['absent']} Absent).";
            if ($stats['unregistered'] > 0) {
                $msg .= " {$stats['unregistered']} unregistered student(s) skipped.";
            }

            return back()
                ->with('attendance_summary', $stats)
                ->with('success', $msg);
        } catch (\Exception $e) {
            return back()->with('error', 'Error during attendance upload: ' . $e->getMessage());
        }
    }

    /**
     * Delete recorded attendance and lecture session for a specific lecture date.
     */
    public function deleteAttendanceDate(Course $course, string $date)
    {
        $user = auth()->user();
        $this->authorizeCourseAccess($course, $user);

        $session = Session::current() ?? Session::latest()->first();
        if (!$session) {
            return back()->with('error', 'Active academic session not found.');
        }

        CourseLectureSession::where('course_id', $course->id)
            ->where('session_id', $session->id)
            ->whereDate('lecture_date', $date)
            ->delete();

        $deleted = StudentCourseAttendance::where('course_id', $course->id)
            ->where('session_id', $session->id)
            ->whereDate('attendance_date', $date)
            ->delete();

        return back()->with('success', "Attendance records for {$date} removed ({$deleted} entries deleted).");
    }

    /**
     * Export complete attendance matrix (Dates as columns, Students as rows).
     * Optionally filtered by department.
     */
    public function exportAttendance(Request $request, Course $course)
    {
        $user = auth()->user();
        $this->authorizeCourseAccess($course, $user);

        $session = Session::current() ?? Session::latest()->first();

        $deptId = $request->query('department_id');
        $regQuery = CourseRegistration::where('course_id', $course->id)
            ->when($session, fn($q) => $q->where('session_id', $session->id))
            ->with(['student.user', 'student.department', 'attendances' => fn($q) => $q->where('course_id', $course->id)->where('session_id', $session?->id)]);

        if ($deptId && $deptId !== 'all') {
            $regQuery->whereHas('student', fn($sq) => $sq->where('department_id', $deptId));
        }

        $registrations = $regQuery->get();

        // Get unique dates sorted chronologically
        $dates = StudentCourseAttendance::where('course_id', $course->id)
            ->when($session, fn($q) => $q->where('session_id', $session->id))
            ->distinct()
            ->orderBy('attendance_date', 'asc')
            ->pluck('attendance_date')
            ->map(fn($d) => $d instanceof \Carbon\CarbonInterface ? $d->format('Y-m-d') : substr((string)$d, 0, 10))
            ->toArray();

        $headers = array_merge(['Matric Number', 'Student Name', 'Department'], $dates, ['Attended', 'Total Classes', 'Attendance %']);

        $callback = function () use ($headers, $dates, $registrations) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headers);

            $totalDates = count($dates);

            foreach ($registrations as $reg) {
                $attMap = $reg->attendances->keyBy(fn($a) => $a->attendance_date instanceof \Carbon\CarbonInterface ? $a->attendance_date->format('Y-m-d') : substr((string)$a->attendance_date, 0, 10));

                $row = [
                    $reg->student?->matriculation_number ?? 'N/A',
                    $reg->student?->user?->name ?? 'Unknown',
                    $reg->student?->department?->name ?? 'N/A',
                ];

                $attendedCount = 0;
                foreach ($dates as $d) {
                    $att = $attMap->get($d);
                    if ($att) {
                        $isPres = ($att->status->value ?? $att->status) === 'present';
                        $row[] = $isPres ? 'P' : 'A';
                        if ($isPres) $attendedCount++;
                    } else {
                        $row[] = '-';
                    }
                }

                $pct = $totalDates > 0 ? round(($attendedCount / $totalDates) * 100, 1) . '%' : 'N/A';
                $row[] = $attendedCount;
                $row[] = $totalDates;
                $row[] = $pct;

                fputcsv($file, $row);
            }

            fclose($file);
        };

        $fileName = "attendance_matrix_{$course->code}_" . now()->format('Y_m_d') . ".csv";

        return response()->stream($callback, 200, [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename={$fileName}",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ]);
    }

    /**
     * Return individual student attendance records for a specific course and lecture date.
     */
    public function attendanceDateDetails(Course $course, string $date)
    {
        $user = auth()->user();
        $this->authorizeCourseAccess($course, $user);

        $currentSession = Session::current() ?? Session::latest()->first();

        $records = StudentCourseAttendance::where('course_id', $course->id)
            ->when($currentSession, fn ($q) => $q->where('session_id', $currentSession->id))
            ->whereDate('attendance_date', $date)
            ->with([
                'student:id,user_id,matriculation_number,department_id',
                'student.user:id,name',
                'student.department:id,name',
            ])
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'student_id' => $r->student_id,
                'student_name' => $r->student?->user?->name ?? 'Unknown',
                'matriculation_number' => $r->student?->matriculation_number ?? 'N/A',
                'department' => $r->student?->department?->name ?? 'Unassigned',
                'status' => strtolower($r->status instanceof \BackedEnum ? (string) $r->status->value : (string) $r->status),
                'remarks' => $r->remarks,
            ])
            ->sortBy('student_name')
            ->values();

        return response()->json([
            'date' => $date,
            'records' => $records,
        ]);
    }

    /**
     * Schedule a Google Meet virtual class for this course.
     */
    public function storeVirtualClass(Request $request, Course $course, GoogleMeetService $googleMeetService)
    {
        $user = auth()->user();
        $this->authorizeCourseAccess($course, $user);

        $validated = $request->validate([
            'topic' => 'required|string|max:255',
            'lecture_date' => 'required|date',
            'start_time' => 'required|date_format:H:i|after_or_equal:07:30|before:17:30',
            'end_time' => 'required|date_format:H:i|after:start_time|before_or_equal:17:30',
            'department_ids' => 'nullable|array',
            'department_ids.*' => 'exists:departments,id',
            'notes' => 'nullable|string|max:500',
        ], [
            'start_time.after_or_equal' => 'Virtual classes can only be scheduled between 7:30 AM and 5:30 PM (no night classes).',
            'start_time.before' => 'Virtual classes can only be scheduled between 7:30 AM and 5:30 PM (no night classes).',
            'end_time.before_or_equal' => 'Virtual classes must end by 5:30 PM (no night classes).',
        ]);

        $session = Session::current() ?? Session::latest()->first();
        if (! $session) {
            return back()->with('error', 'Active academic session not found.');
        }

        if (! $googleMeetService->isConnected()) {
            return back()->with('error', 'Google Workspace account is not connected. Ask an administrator to connect it in System Settings.');
        }

        try {
            $meetData = $googleMeetService->createVirtualClassSpace($course, $validated);
        } catch (\Throwable $e) {
            return back()->with('error', 'Failed to create Google Meet room: ' . $e->getMessage());
        }

        $deptIds = ! empty($validated['department_ids']) ? array_values(array_filter($validated['department_ids'])) : null;
        $deptNames = $deptIds ? Department::whereIn('id', $deptIds)->pluck('name')->toArray() : null;

        $lectureSession = CourseLectureSession::create([
            'course_id' => $course->id,
            'session_id' => $session->id,
            'lecture_date' => $validated['lecture_date'],
            'is_virtual' => true,
            'topic' => $validated['topic'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'meeting_url' => $meetData['meeting_url'],
            'google_event_id' => $meetData['google_event_id'] ?? null,
            'meet_space_name' => $meetData['meet_space_name'] ?? null,
            'department_ids' => $deptIds,
            'department_names' => $deptNames,
            'notes' => $validated['notes'] ?? null,
            'recorded_by' => $user->id,
        ]);

        // Schedule automatic Google Meet attendance sync 30 minutes after class ends
        $endDateTime = \Carbon\Carbon::parse("{$validated['lecture_date']} {$validated['end_time']}")->addMinutes(30);
        if ($endDateTime->isFuture()) {
            SyncGoogleMeetAttendanceJob::dispatch($lectureSession->id)->delay($endDateTime);
        }

        return back()->with('success', "Virtual class scheduled! Google Meet room created: {$lectureSession->meeting_url}");
    }

    /**
     * Sync participants from Google Meet REST API v2 for a virtual class.
     */
    public function syncVirtualAttendance(Course $course, CourseLectureSession $lectureSession, GoogleMeetService $googleMeetService)
    {
        $user = auth()->user();
        $this->authorizeCourseAccess($course, $user);

        if ($lectureSession->course_id !== $course->id || ! $lectureSession->is_virtual) {
            abort(404);
        }

        try {
            $result = $googleMeetService->syncParticipants($lectureSession);

            return back()->with($result['restricted'] ? 'warning' : 'success', $result['message']);
        } catch (\Throwable $e) {
            return back()->with('error', 'Failed to sync Google Meet attendance: ' . $e->getMessage());
        }
    }

    /**
     * Return JSON attendee list for a virtual class session.
     */
    public function virtualAttendanceReport(Course $course, CourseLectureSession $lectureSession)
    {
        $user = auth()->user();
        $this->authorizeCourseAccess($course, $user);

        if ($lectureSession->course_id !== $course->id || ! $lectureSession->is_virtual) {
            abort(404);
        }

        $attendees = VirtualClassAttendance::where('course_lecture_session_id', $lectureSession->id)
            ->with(['student:id,user_id,matriculation_number,department_id', 'student.user:id,name,email', 'student.department:id,name'])
            ->orderBy('joined_at', 'asc')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'student_name' => $a->student?->user?->name ?? $a->participant_name ?? 'Guest',
                'matriculation_number' => $a->student?->matriculation_number ?? 'Unmatched',
                'email' => $a->student?->user?->email ?? $a->participant_email ?? '—',
                'department' => $a->student?->department?->name ?? '—',
                'joined_at' => $a->joined_at?->format('M d, Y h:i A') ?? '—',
                'left_at' => $a->left_at?->format('h:i A') ?? '—',
                'duration_minutes' => $a->duration_minutes,
                'source' => $a->source,
            ])
            ->values();

        return response()->json([
            'session' => [
                'id' => $lectureSession->id,
                'topic' => $lectureSession->topic ?: $course->title,
                'lecture_date' => $lectureSession->lecture_date?->format('M d, Y'),
                'meeting_url' => $lectureSession->meeting_url,
                'attendance_synced_at' => $lectureSession->attendance_synced_at?->diffForHumans(),
            ],
            'attendees' => $attendees,
        ]);
    }

    /**
     * Export virtual class attendees as CSV.
     */
    public function exportVirtualAttendance(Course $course, CourseLectureSession $lectureSession)
    {
        $user = auth()->user();
        $this->authorizeCourseAccess($course, $user);

        if ($lectureSession->course_id !== $course->id || ! $lectureSession->is_virtual) {
            abort(404);
        }

        $attendees = VirtualClassAttendance::where('course_lecture_session_id', $lectureSession->id)
            ->with(['student.user', 'student.department'])
            ->orderBy('joined_at', 'asc')
            ->get();

        $filename = "{$course->code}_virtual_attendance_" . ($lectureSession->lecture_date?->format('Y-m-d') ?? 'session') . '.csv';

        return response()->streamDownload(function () use ($attendees) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Student Name', 'Matric No.', 'Email', 'Department', 'Joined At', 'Left At', 'Duration (mins)', 'Source']);

            foreach ($attendees as $a) {
                fputcsv($handle, [
                    $a->student?->user?->name ?? $a->participant_name ?? 'Guest',
                    $a->student?->matriculation_number ?? 'Unmatched',
                    $a->student?->user?->email ?? $a->participant_email ?? '',
                    $a->student?->department?->name ?? '',
                    $a->joined_at?->toDateTimeString() ?? '',
                    $a->left_at?->toDateTimeString() ?? '',
                    $a->duration_minutes ?? '',
                    $a->source,
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
