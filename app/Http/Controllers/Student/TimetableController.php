<?php

namespace App\Http\Controllers\Student;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\Controller;
use App\Models\CourseLectureSession;
use App\Models\CourseRegistration;
use App\Models\ExamSchedule;
use App\Models\Session;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentCourseAttendance;
use App\Models\VirtualClassAttendance;
use App\Services\AcademicCacheService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class TimetableController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $student = Student::where('user_id', $user->id)
            ->whereNotNull('current_level')
            ->whereNotNull('department_id')
            ->with(['department'])
            ->first();

        // If no student profile or level/dept not set, can't show timetable
        if (!$student) {
            return redirect()->route('dashboard')->with('error', 'Please update your profile with department and level to view timetable.');
        }

        $currentSession = AcademicCacheService::getCurrentSession();
        $currentSemester = AcademicCacheService::getCurrentSemester() 
            ?? ($student->current_semester_id ? Semester::find($student->current_semester_id) : Semester::where('is_current', true)->first());

        $globalPublished = filter_var(\App\Models\SystemSetting::get('publish_exam_timetable', false), FILTER_VALIDATE_BOOLEAN);
        $hasPublishedExercise = \App\Models\Exam::where('is_published', true)->exists();
        $isExamPublished = $globalPublished || $hasPublishedExercise;

        $timetables = [];
        $examSchedules = [];
        $virtualClasses = [];

        if ($currentSession && $currentSemester) {
            // 1. Weekly Class Timetable (Always accessible to active students)
            $timetables = AcademicCacheService::getStudentTimetable($student->id, $currentSession->id, $currentSemester->id);

            $registeredCourseIds = CourseRegistration::where('student_id', $student->id)
                ->where('session_id', $currentSession->id)
                ->pluck('course_id');

            // 1b. Live & Upcoming Virtual Classes (Google Meet)
            $virtualClasses = CourseLectureSession::with('course:id,code,title')
                ->whereIn('course_id', $registeredCourseIds)
                ->where('session_id', $currentSession->id)
                ->where('is_virtual', true)
                ->whereDate('lecture_date', '>=', now()->toDateString())
                ->orderBy('lecture_date', 'asc')
                ->orderBy('start_time', 'asc')
                ->get()
                ->filter(fn ($vs) => $vs->appliesToDepartment($student->department_id))
                ->map(fn ($vs) => [
                    'id' => $vs->id,
                    'course_code' => $vs->course?->code ?? 'COURSE',
                    'course_title' => $vs->course?->title ?? '',
                    'topic' => $vs->topic ?: ($vs->course?->title ?? 'Virtual Lecture'),
                    'lecture_date' => $vs->lecture_date?->format('Y-m-d'),
                    'formatted_date' => $vs->lecture_date?->format('D, M d, Y'),
                    'start_time' => $vs->start_time,
                    'end_time' => $vs->end_time,
                    'is_live' => $vs->isLiveNow(),
                ])
                ->values();

            // 2. Exam Timetable for Registered Courses (Only if published by admin)
            if ($isExamPublished) {
                $examSchedules = ExamSchedule::with(['course', 'department', 'session', 'semester'])
                    ->whereIn('course_id', $registeredCourseIds)
                    ->where('session_id', $currentSession->id)
                    ->orderBy('exam_date', 'asc')
                    ->orderBy('start_time', 'asc')
                    ->get();
            }
        }

        return Inertia::render('Student/Timetable/Index', [
            'student' => $student,
            'timetables' => $timetables,
            'virtualClasses' => $virtualClasses,
            'examSchedules' => $examSchedules,
            'isExamPublished' => $isExamPublished,
            'session' => $currentSession,
            'semester' => $currentSemester,
        ]);
    }

    public function joinVirtualClass(Request $request, CourseLectureSession $lectureSession)
    {
        if (! $lectureSession->is_virtual || ! $lectureSession->meeting_url) {
            abort(404, 'Virtual class link is not available.');
        }

        $user = Auth::user();
        $student = Student::where('user_id', $user->id)->first();
        if (! $student) {
            abort(403, 'Student profile not found.');
        }

        $registration = CourseRegistration::where('student_id', $student->id)
            ->where('course_id', $lectureSession->course_id)
            ->where('session_id', $lectureSession->session_id)
            ->first();

        if (! $registration || ! $lectureSession->appliesToDepartment($student->department_id)) {
            abort(403, 'You are not registered for this virtual class.');
        }

        $existing = VirtualClassAttendance::where('course_lecture_session_id', $lectureSession->id)
            ->where('student_id', $student->id)
            ->first();

        if ($existing) {
            $existing->update([
                'joined_at' => $existing->joined_at ?? now(),
                'source' => $existing->source === 'google_meet_api' ? 'both' : 'portal_join',
                'ip_address' => $request->ip(),
            ]);
        } else {
            VirtualClassAttendance::create([
                'course_lecture_session_id' => $lectureSession->id,
                'student_id' => $student->id,
                'participant_name' => $user->name,
                'participant_email' => $user->email,
                'joined_at' => now(),
                'source' => 'portal_join',
                'ip_address' => $request->ip(),
            ]);
        }

        if ($lectureSession->isLiveNow() || $lectureSession->lecture_date?->isToday()) {
            StudentCourseAttendance::updateOrCreate(
                [
                    'course_registration_id' => $registration->id,
                    'attendance_date' => $lectureSession->lecture_date->format('Y-m-d'),
                ],
                [
                    'course_lecture_session_id' => $lectureSession->id,
                    'student_id' => $student->id,
                    'course_id' => $lectureSession->course_id,
                    'session_id' => $lectureSession->session_id,
                    'status' => AttendanceStatus::PRESENT,
                    'recorded_by' => $lectureSession->recorded_by,
                ]
            );
        }

        return Inertia::location($lectureSession->meeting_url);
    }
}
