<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseLectureSession;
use App\Models\VirtualClassAttendance;
use App\Services\AcademicCacheService;
use App\Services\GoogleMeetService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VirtualClassController extends Controller
{
    public function index(Request $request)
    {
        $defaultSession = AcademicCacheService::getCurrentSession();
        $sessionId = $request->input('session_id', $defaultSession?->id ?? 'all');
        $facultyId = $request->input('faculty_id', 'all');
        $departmentId = $request->input('department_id', 'all');
        $programmeId = $request->input('programme_id', 'all');
        $search = trim((string) $request->input('search', ''));

        $query = CourseLectureSession::query()
            ->where('is_virtual', true)
            ->with([
                'course:id,code,title,department_id,programme_id',
                'course.department:id,name,faculty_id',
                'course.department.faculty:id,name',
                'course.programme:id,name',
                'session:id,name',
                'recordedBy:id,name',
            ])
            ->withCount('virtualAttendances')
            ->when($sessionId && $sessionId !== 'all', fn ($q) => $q->where('session_id', $sessionId))
            ->when($facultyId && $facultyId !== 'all', function ($q) use ($facultyId) {
                $q->whereHas('course.department', fn ($dq) => $dq->where('faculty_id', $facultyId));
            })
            ->when($departmentId && $departmentId !== 'all', function ($q) use ($departmentId) {
                $q->where(function ($sub) use ($departmentId) {
                    $sub->whereHas('course', fn ($cq) => $cq->where('department_id', $departmentId))
                        ->orWhereJsonContains('department_ids', $departmentId);
                });
            })
            ->when($programmeId && $programmeId !== 'all', function ($q) use ($programmeId) {
                $q->whereHas('course', fn ($cq) => $cq->where('programme_id', $programmeId));
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('topic', 'like', "%{$search}%")
                        ->orWhereHas('course', fn ($cq) => $cq->where('code', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%"))
                        ->orWhereHas('recordedBy', fn ($uq) => $uq->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('lecture_date', 'desc')
            ->orderBy('start_time', 'desc');

        $virtualClasses = $query->paginate(20)->withQueryString()->through(fn ($vs) => [
            'id' => $vs->id,
            'course_id' => $vs->course_id,
            'course_code' => $vs->course?->code ?? 'N/A',
            'course_title' => $vs->course?->title ?? 'Untitled Course',
            'faculty_name' => $vs->course?->department?->faculty?->name ?? '—',
            'department_name' => $vs->course?->department?->name ?? '—',
            'programme_name' => $vs->course?->programme?->name ?? 'All Programmes',
            'session_name' => $vs->session?->name ?? '—',
            'lecturer_name' => $vs->recordedBy?->name ?? 'Unassigned',
            'topic' => $vs->topic ?: ($vs->course?->title ?? 'Virtual Class'),
            'lecture_date' => $vs->lecture_date?->format('Y-m-d'),
            'formatted_date' => $vs->lecture_date?->format('M d, Y') ?? '—',
            'start_time' => $vs->start_time,
            'end_time' => $vs->end_time,
            'meeting_url' => $vs->meeting_url,
            'attendees_count' => $vs->virtual_attendances_count,
            'attendance_synced_at' => $vs->attendance_synced_at?->diffForHumans(),
            'is_live' => $vs->isLiveNow(),
        ]);

        return Inertia::render('Admin/VirtualClasses/Index', [
            'virtualClasses' => $virtualClasses,
            'filters' => [
                'session_id' => $sessionId,
                'faculty_id' => $facultyId,
                'department_id' => $departmentId,
                'programme_id' => $programmeId,
                'search' => $search,
            ],
            'sessions' => AcademicCacheService::getSessions(),
            'faculties' => AcademicCacheService::getAllFaculties(),
            'departments' => AcademicCacheService::getAllDepartments(),
            'programmes' => AcademicCacheService::getAllProgrammes(),
        ]);
    }

    public function attendance(CourseLectureSession $lectureSession)
    {
        if (! $lectureSession->is_virtual) {
            abort(404);
        }

        $lectureSession->loadMissing('course:id,code,title');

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
                'course_code' => $lectureSession->course?->code,
                'topic' => $lectureSession->topic ?: ($lectureSession->course?->title ?? 'Virtual Class'),
                'lecture_date' => $lectureSession->lecture_date?->format('M d, Y'),
                'meeting_url' => $lectureSession->meeting_url,
                'attendance_synced_at' => $lectureSession->attendance_synced_at?->diffForHumans(),
            ],
            'attendees' => $attendees,
        ]);
    }

    public function syncAttendance(CourseLectureSession $lectureSession, GoogleMeetService $googleMeetService)
    {
        if (! $lectureSession->is_virtual) {
            abort(404);
        }

        try {
            $result = $googleMeetService->syncParticipants($lectureSession);

            return back()->with($result['restricted'] ? 'warning' : 'success', $result['message']);
        } catch (\Throwable $e) {
            return back()->with('error', 'Failed to sync Google Meet attendance: ' . $e->getMessage());
        }
    }

    public function exportAttendance(CourseLectureSession $lectureSession)
    {
        if (! $lectureSession->is_virtual) {
            abort(404);
        }

        $lectureSession->loadMissing('course:id,code');

        $attendees = VirtualClassAttendance::where('course_lecture_session_id', $lectureSession->id)
            ->with(['student.user', 'student.department'])
            ->orderBy('joined_at', 'asc')
            ->get();

        $code = $lectureSession->course?->code ?? 'virtual';
        $filename = "{$code}_virtual_attendance_" . ($lectureSession->lecture_date?->format('Y-m-d') ?? 'session') . '.csv';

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
