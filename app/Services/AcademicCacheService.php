<?php

namespace App\Services;

use App\Models\Faculty;
use App\Models\Department;
use App\Models\Programme;
use App\Models\State;
use App\Models\Scholarship;
use App\Models\Session;
use Illuminate\Support\Facades\Cache;

class AcademicCacheService
{
    const TTL = 86400; // 24 hours

    public static function getFaculties(bool $onlyActive = true)
    {
        $cacheKey = $onlyActive ? 'faculties_with_active_departments' : 'faculties_with_departments';

        return Cache::remember($cacheKey, self::TTL, function () use ($onlyActive) {
            $query = Faculty::orderBy('name');
            if ($onlyActive) {
                $query->where('is_active', true);
            }
            return $query->with(['departments' => function ($q) use ($onlyActive) {
                if ($onlyActive) {
                    $q->where('is_active', true);
                }
                $q->orderBy('name');
            }])->get(['id', 'name']);
        });
    }

    public static function getProgrammes(bool $onlyActive = true)
    {
        $cacheKey = $onlyActive ? 'active_programmes_list_v2' : 'all_programmes_list_v2';

        return Cache::remember($cacheKey, self::TTL, function () use ($onlyActive) {
            $query = Programme::orderBy('name');
            if ($onlyActive) {
                $query->where('is_active', true);
            }
            return $query->get(['id', 'name', 'department_id', 'is_active', 'type', 'academic_stream', 'calendar_type', 'matric_format']);
        });
    }

    public static function getStates()
    {
        return Cache::remember('states_with_lgas', self::TTL, function () {
            return State::with('lgas:id,name,state_id')->orderBy('name')->get(['id', 'name']);
        });
    }

    public static function getScholarships()
    {
        return Cache::remember('all_scholarships', self::TTL, function () {
            return Scholarship::where('is_active', true)->orderBy('name')->get();
        });
    }

    public static function getSessions()
    {
        return Cache::remember('academic_sessions_list', self::TTL, function () {
            return Session::latest()->get(['id', 'name', 'academic_stream', 'calendar_type', 'is_current']);
        });
    }

    public static function getSessionsForStream(string $stream = 'UG')
    {
        $stream = strtoupper($stream);

        return Cache::remember("academic_sessions_list_{$stream}", self::TTL, function () use ($stream) {
            return Session::where('academic_stream', $stream)
                ->orderBy('start_date', 'desc')
                ->latest('id')
                ->get(['id', 'name', 'academic_stream', 'calendar_type', 'is_current']);
        });
    }

    public static function getCurrentSemesterForStream(string $stream = 'UG', string $calendarType = 'semester')
    {
        $stream = strtoupper($stream);
        $calendarType = strtolower($calendarType);
        $cacheKey = "current_semester_{$stream}_{$calendarType}";

        return Cache::remember($cacheKey, self::TTL, function () use ($stream, $calendarType) {
            $session = self::getCurrentSessionForStream($stream, $calendarType);
            if (! $session) {
                return null;
            }

            return \App\Models\Semester::where('session_id', $session->id)
                ->where('is_current', true)
                ->with('session')
                ->first()
                ?? \App\Models\Semester::where('session_id', $session->id)
                    ->orderBy('name', 'asc')
                    ->with('session')
                    ->first();
        });
    }

    public static function getCurrentSession()
    {
        return Cache::remember('current_session', self::TTL, function () {
            $session = Session::where('is_current', true)->first();
            if (!$session) {
                $session = Session::orderBy('start_date', 'desc')->first() ?? Session::latest('id')->first();
                if ($session) {
                    Session::where('id', $session->id)->update(['is_current' => true]);
                    $session->is_current = true;
                }
            }
            return $session;
        });
    }

    public static function getCurrentSessionForStream(string $stream = 'UG', string $calendarType = 'semester')
    {
        $stream = strtoupper($stream);
        $calendarType = strtolower($calendarType);
        $cacheKey = "current_session_{$stream}_{$calendarType}";

        return Cache::remember($cacheKey, self::TTL, function () use ($stream, $calendarType) {
            $session = Session::where('is_current', true)
                ->where('academic_stream', $stream)
                ->where('calendar_type', $calendarType)
                ->first();

            if (!$session && $stream === 'UG' && $calendarType === 'semester') {
                $session = Session::where('is_current', true)->first();
            }

            return $session;
        });
    }

    public static function getCurrentSemester()
    {
        return Cache::remember('current_semester', self::TTL, function () {
            $session = self::getCurrentSession();
            if (!$session) return null;

            $semester = \App\Models\Semester::where('session_id', $session->id)
                ->where('is_current', true)
                ->with('session')
                ->first();

            if (!$semester) {
                $semester = \App\Models\Semester::where('session_id', $session->id)
                    ->orderBy('name', 'asc')
                    ->with('session')
                    ->first();

                if ($semester) {
                    \App\Models\Semester::where('id', $semester->id)->update(['is_current' => true]);
                    $semester->is_current = true;
                }
            }

            return $semester;
        });
    }

    public static function getSemesters()
    {
        return Cache::remember('all_semesters_list', self::TTL, function () {
            return \App\Models\Semester::orderBy('name', 'asc')->get();
        });
    }

    public static function getAllFaculties(bool $onlyActive = true)
    {
        $cacheKey = $onlyActive ? 'all_active_faculties' : 'all_faculties';
        return Cache::remember($cacheKey, self::TTL, function () use ($onlyActive) {
            $query = Faculty::orderBy('name');
            if ($onlyActive) {
                $query->where('is_active', true);
            }
            return $query->get();
        });
    }

    public static function getAllDepartments(bool $onlyActive = true)
    {
        $cacheKey = $onlyActive ? 'all_active_departments' : 'all_departments';
        return Cache::remember($cacheKey, self::TTL, function () use ($onlyActive) {
            $query = Department::orderBy('name');
            if ($onlyActive) {
                $query->where('is_active', true);
            }
            return $query->get();
        });
    }

    public static function getAcademicDepartments(bool $onlyActive = true)
    {
        $cacheKey = $onlyActive ? 'active_academic_departments' : 'academic_departments';
        return Cache::remember($cacheKey, self::TTL, function () use ($onlyActive) {
            $query = Department::where('is_academic', true)->orderBy('name');
            if ($onlyActive) {
                $query->where('is_active', true);
            }
            return $query->get();
        });
    }

    public static function getAllProgrammes(bool $onlyActive = true)
    {
        $cacheKey = $onlyActive ? 'all_active_programmes' : 'all_programmes';
        return Cache::remember($cacheKey, self::TTL, function () use ($onlyActive) {
            $query = Programme::orderBy('name');
            if ($onlyActive) {
                $query->where('is_active', true);
            }
            return $query->get();
        });
    }

    public static function getAllCourses(bool $onlyActive = true)
    {
        $cacheKey = $onlyActive ? 'all_active_courses_lookup' : 'all_courses_lookup';
        return Cache::remember($cacheKey, self::TTL, function () use ($onlyActive) {
            $query = \App\Models\Course::select('id', 'code', 'title', 'units')->orderBy('code');
            if ($onlyActive) {
                $query->where('is_active', true);
            }
            return $query->get();
        });
    }

    public static function getAcademicStats()
    {
        return Cache::remember('academic_stats_summary', 3600, function () {
            return [
                'faculties' => \App\Models\Faculty::count(),
                'departments' => \App\Models\Department::count(),
                'academic_departments' => \App\Models\Department::where('is_academic', true)->count(),
                'programmes' => \App\Models\Programme::count(),
                'courses' => \App\Models\Course::count(),
                'units' => \App\Models\Unit::count(),
            ];
        });
    }

    public static function getFacultiesFull()
    {
        return Cache::remember('faculties_with_departments_full', self::TTL, fn() => Faculty::with('departments.units')->get());
    }

    public static function getFacultiesWithProgrammes(bool $onlyActive = true)
    {
        $cacheKey = $onlyActive ? 'faculties_with_departments_and_active_programmes' : 'faculties_with_departments_and_programmes';

        return Cache::remember($cacheKey, self::TTL, function () use ($onlyActive) {
            return Faculty::with([
                'departments' => function ($deptQuery) use ($onlyActive) {
                    if ($onlyActive) {
                        $deptQuery->whereHas('programmes', fn ($q) => $q->where('is_active', true));
                    }
                    $deptQuery->orderBy('name');
                },
                'departments.programmes' => function ($query) use ($onlyActive) {
                    if ($onlyActive) {
                        $query->where('is_active', true);
                    }
                    $query->orderBy('name');
                },
            ])
            ->when($onlyActive, function ($facultyQuery) {
                $facultyQuery->whereHas('departments.programmes', fn ($q) => $q->where('is_active', true));
            })
            ->orderBy('name')
            ->get();
        });
    }

    public static function getNonAcademicDepartments()
    {
        return Cache::remember('non_academic_departments', self::TTL, fn() => \App\Models\Department::whereNull('faculty_id')->with('units')->get());
    }

    public static function getDesignations()
    {
        return Cache::remember('staff_designations_list', 3600, function () {
            return \App\Models\Designation::where('is_active', true)
                ->orderBy('name')
                ->pluck('name')
                ->toArray();
        });
    }

    public static function getStudentTimetable($studentId, $sessionId, $semesterId = null)
    {
        $version = Cache::rememberForever('timetable_cache_version', fn() => time());
        $cacheKey = "timetable_v{$version}_student_{$studentId}_{$sessionId}" . ($semesterId ? "_{$semesterId}" : "");

        return Cache::remember($cacheKey, self::TTL, function () use ($studentId, $sessionId, $semesterId) {
            $query = \App\Models\CourseRegistration::where('student_id', $studentId)
                ->where('session_id', $sessionId);
            if ($semesterId) {
                $query->where('semester_id', $semesterId);
            }
            $registeredCourseIds = $query->pluck('course_id');

            $timetableQuery = \App\Models\Timetable::where('session_id', $sessionId)
                ->whereIn('course_id', $registeredCourseIds);
            if ($semesterId) {
                $timetableQuery->where('semester_id', $semesterId);
            }
            return $timetableQuery->with([
                'course',
                'course.allocations' => function ($q) use ($sessionId) {
                    $q->where('session_id', $sessionId)->with('staff.user');
                }
            ])
            ->orderByRaw("FIELD(day, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday')")
            ->orderBy('start_time')
            ->get();
        });
    }

    public static function getStaffTimetable($staffId, $sessionId)
    {
        $version = Cache::rememberForever('timetable_cache_version', fn() => time());
        $cacheKey = "timetable_v{$version}_staff_{$staffId}_{$sessionId}";

        return Cache::remember($cacheKey, self::TTL, function () use ($staffId, $sessionId) {
            $staff = \App\Models\Staff::with(['allocations' => function ($q) use ($sessionId) {
                $q->where('session_id', $sessionId);
            }])->find($staffId);

            if (!$staff) {
                return collect();
            }

            $courseIds = $staff->allocations->pluck('course_id');

            return \App\Models\Timetable::whereIn('course_id', $courseIds)
                ->where('session_id', $sessionId)
                ->with(['course'])
                ->orderByRaw("FIELD(day, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday')")
                ->orderBy('start_time')
                ->get();
        });
    }

    public static function clearTimetableCache()
    {
        Cache::forever('timetable_cache_version', time());
    }

    public static function getSystemSettings()
    {
        return Cache::remember('system_settings_array', self::TTL, function () {
            return [
                'enable_exam_card_download' => filter_var(\App\Models\SystemSetting::get('enable_exam_card_download', true), FILTER_VALIDATE_BOOLEAN),
                'enable_hostel_booking' => filter_var(\App\Models\SystemSetting::get('enable_hostel_booking', true), FILTER_VALIDATE_BOOLEAN),
                'promote_pending_payments' => filter_var(\App\Models\SystemSetting::get('promote_pending_payments', false), FILTER_VALIDATE_BOOLEAN),
            ];
        });
    }

    public static function getStaffList()
    {
        return Cache::remember('staff_list_for_dropdowns', self::TTL, function () {
            return \App\Models\Staff::with('user:id,name')->select('id', 'user_id', 'staff_number')->get()->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->user?->name ?? 'Staff Member',
                'staff_number' => $s->staff_number ?? 'N/A',
            ])->toArray();
        });
    }

    public static function getExamBuildings()
    {
        return Cache::remember('exam_buildings_active', self::TTL, function () {
            return \App\Models\Building::usableForExams()->active()->orderBy('name')->get();
        });
    }

    public static function getFeeTypes()
    {
        return Cache::remember('all_fee_types_list', self::TTL, function () {
            return \App\Models\FeeType::orderBy('name')->get();
        });
    }

    public static function clearAll()
    {
        self::clearTimetableCache();
        Cache::forget('faculties_with_departments');
        Cache::forget('faculties_with_active_departments');
        Cache::forget('faculties_with_departments_and_programmes');
        Cache::forget('faculties_with_departments_and_active_programmes');
        Cache::forget('all_programmes_list');
        Cache::forget('all_programmes_list_v2');
        Cache::forget('active_programmes_list_v2');
        Cache::forget('states_with_lgas');
        Cache::forget('all_scholarships');
        Cache::forget('academic_sessions_list');
        Cache::forget('academic_sessions_list_UG');
        Cache::forget('academic_sessions_list_PG');
        Cache::forget('current_session');
        Cache::forget('current_session_UG_semester');
        Cache::forget('current_session_PG_semester');
        Cache::forget('current_session_PG_trimester');
        Cache::forget('current_semester');
        Cache::forget('current_semester_UG_semester');
        Cache::forget('current_semester_PG_semester');
        Cache::forget('current_semester_PG_trimester');
        Cache::forget('all_semesters_list');
        Cache::forget('all_faculties');
        Cache::forget('all_active_faculties');
        Cache::forget('all_departments');
        Cache::forget('all_active_departments');
        Cache::forget('academic_departments');
        Cache::forget('active_academic_departments');
        Cache::forget('all_programmes');
        Cache::forget('all_active_programmes');
        Cache::forget('faculties_with_departments_full');
        Cache::forget('non_academic_departments');
        Cache::forget('all_system_settings');
        Cache::forget('system_settings_array');
        Cache::forget('staff_designations_list');
        Cache::forget('all_courses_lookup');
        Cache::forget('all_active_courses_lookup');
        Cache::forget('staff_list_for_dropdowns');
        Cache::forget('exam_buildings_active');
        Cache::forget('all_fee_types_list');
        Cache::forget('summer_registration_open_UG');
        Cache::forget('summer_registration_open_PG');
        Cache::forget('all_fee_types_list');
        Cache::forget('public_programmes_fees_schedule');
        Cache::forget('public_programmes_fees_schedule_v2');
        Cache::forget('academic_stats_summary');
    }
}
