<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Models\Course;
use App\Models\CourseAllocation;
use App\Models\CourseLectureSession;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentCourseAttendance;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\VirtualClassAttendance;
use App\Services\GoogleMeetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class VirtualClassGoogleMeetTest extends TestCase
{
    use RefreshDatabase;

    protected User $lecturerUser;
    protected User $enrolledStudentUser;
    protected User $unenrolledStudentUser;
    protected Student $enrolledStudent;
    protected Student $unenrolledStudent;
    protected Session $session;
    protected Semester $semester;
    protected Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $faculty = Faculty::create(['name' => 'Sciences', 'code' => 'SCI', 'is_active' => true]);
        $dept = Department::create(['name' => 'Computer Science', 'code' => 'CSC', 'faculty_id' => $faculty->id, 'is_active' => true]);
        $prog = Programme::create(['name' => 'B.Sc Computer Science', 'type' => 'UG', 'department_id' => $dept->id, 'max_credit_units' => 24, 'is_active' => true]);

        $this->session = Session::create([
            'name' => '2026/2027',
            'start_date' => now()->subMonths(1),
            'end_date' => now()->addMonths(8),
            'is_current' => true,
        ]);

        $this->semester = Semester::create([
            'session_id' => $this->session->id,
            'name' => 'First Semester',
            'is_current' => true,
        ]);

        $this->course = Course::create([
            'code' => 'CSC 301',
            'title' => 'Database Systems',
            'units' => 3,
            'department_id' => $dept->id,
            'level' => 300,
            'semester' => 1,
            'is_active' => true,
        ]);

        $this->lecturerUser = User::create([
            'name' => 'Dr. Ada Lovelace',
            'email' => 'ada@miu.edu.ng',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $this->lecturerUser->assignRole(['lecturer', 'staff']);
        $this->lecturerUser->givePermissionTo(['view_results', 'access_staff_portal']);

        $staff = Staff::create([
            'user_id' => $this->lecturerUser->id,
            'staff_number' => 'STF/001',
            'department_id' => $dept->id,
            'designation' => 'Senior Lecturer',
        ]);

        CourseAllocation::create([
            'course_id' => $this->course->id,
            'staff_id' => $staff->id,
            'session_id' => $this->session->id,
            'role' => 'lecturer',
        ]);

        $this->enrolledStudentUser = User::create([
            'name' => 'John Enrolled',
            'email' => 'john@student.miu.edu.ng',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $this->enrolledStudentUser->assignRole('student');

        $this->enrolledStudent = Student::create([
            'user_id' => $this->enrolledStudentUser->id,
            'matric_number' => 'MIU/2024/001',
            'matriculation_number' => 'MIU/2024/001',
            'department_id' => $dept->id,
            'programme_id' => $prog->id,
            'faculty_id' => $faculty->id,
            'current_level' => 300,
            'current_session_id' => $this->session->id,
            'current_semester_id' => $this->semester->id,
            'academic_stream' => 'UG',
        ]);
        Cache::put("student_profile_completed_{$this->enrolledStudent->id}", true, 3600);

        CourseRegistration::create([
            'student_id' => $this->enrolledStudent->id,
            'course_id' => $this->course->id,
            'session_id' => $this->session->id,
            'semester_id' => $this->semester->id,
        ]);

        $this->unenrolledStudentUser = User::create([
            'name' => 'Jane Unenrolled',
            'email' => 'jane@student.miu.edu.ng',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $this->unenrolledStudentUser->assignRole('student');

        $this->unenrolledStudent = Student::create([
            'user_id' => $this->unenrolledStudentUser->id,
            'matric_number' => 'MIU/2024/002',
            'matriculation_number' => 'MIU/2024/002',
            'department_id' => $dept->id,
            'programme_id' => $prog->id,
            'faculty_id' => $faculty->id,
            'current_level' => 300,
            'current_session_id' => $this->session->id,
            'current_semester_id' => $this->semester->id,
            'academic_stream' => 'UG',
        ]);
        Cache::put("student_profile_completed_{$this->unenrolledStudent->id}", true, 3600);
    }

    public function test_lecturer_can_schedule_virtual_class_and_store_meet_metadata(): void
    {
        $mock = Mockery::mock(GoogleMeetService::class);
        $mock->shouldReceive('isConnected')->once()->andReturn(true);
        $mock->shouldReceive('createVirtualClassSpace')->once()->andReturn([
            'meeting_url' => 'https://meet.google.com/abc-defg-hij',
            'google_event_id' => 'evt_12345',
            'meet_space_name' => 'spaces/xyz987',
        ]);
        $this->app->instance(GoogleMeetService::class, $mock);

        $response = $this->actingAs($this->lecturerUser)->post(
            route('admin.teaching.courses.virtual_classes.store', $this->course->id),
            [
                'topic' => 'Week 1: Relational Algebra',
                'lecture_date' => now()->toDateString(),
                'start_time' => '10:00',
                'end_time' => '12:00',
            ]
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('course_lecture_sessions', [
            'course_id' => $this->course->id,
            'session_id' => $this->session->id,
            'is_virtual' => true,
            'topic' => 'Week 1: Relational Algebra',
            'meeting_url' => 'https://meet.google.com/abc-defg-hij',
            'google_event_id' => 'evt_12345',
            'meet_space_name' => 'spaces/xyz987',
        ]);
    }

    public function test_enrolled_student_joining_records_attendance_and_redirects_while_unenrolled_gets_403(): void
    {
        $lectureSession = CourseLectureSession::create([
            'course_id' => $this->course->id,
            'session_id' => $this->session->id,
            'lecture_date' => now()->toDateString(),
            'is_virtual' => true,
            'topic' => 'Live Lecture',
            'start_time' => now()->subMinutes(5)->format('H:i'),
            'end_time' => now()->addMinutes(55)->format('H:i'),
            'meeting_url' => 'https://meet.google.com/live-room-123',
            'meet_space_name' => 'spaces/live123',
            'recorded_by' => $this->lecturerUser->id,
        ]);

        // Unenrolled student is blocked
        $this->actingAs($this->unenrolledStudentUser)
            ->get(route('student.virtual_classes.join', $lectureSession->id))
            ->assertStatus(403);

        // Enrolled student is logged and redirected to Google Meet URL
        $response = $this->actingAs($this->enrolledStudentUser)
            ->get(route('student.virtual_classes.join', $lectureSession->id));

        $response->assertRedirect('https://meet.google.com/live-room-123');

        $this->assertDatabaseHas('virtual_class_attendances', [
            'course_lecture_session_id' => $lectureSession->id,
            'student_id' => $this->enrolledStudent->id,
            'source' => 'portal_join',
        ]);

        $this->assertDatabaseHas('student_course_attendances', [
            'course_lecture_session_id' => $lectureSession->id,
            'student_id' => $this->enrolledStudent->id,
            'status' => AttendanceStatus::PRESENT->value,
        ]);
    }

    public function test_sync_participants_matches_students_and_updates_duration_and_course_attendance(): void
    {
        SystemSetting::set('google_meet_access_token', Crypt::encryptString('fake-access-token'));
        SystemSetting::set('google_meet_token_expires_at', now()->addHour()->toIso8601String());

        $lectureSession = CourseLectureSession::create([
            'course_id' => $this->course->id,
            'session_id' => $this->session->id,
            'lecture_date' => now()->toDateString(),
            'is_virtual' => true,
            'topic' => 'Synced Lecture',
            'meeting_url' => 'https://meet.google.com/sync-room-456',
            'meet_space_name' => 'spaces/sync456',
            'recorded_by' => $this->lecturerUser->id,
        ]);

        Http::fake([
            'https://meet.googleapis.com/v2/conferenceRecords/*/participants*' => Http::response([
                'participants' => [
                    [
                        'signedinUser' => [
                            'displayName' => 'John Enrolled',
                            'email' => 'john@student.miu.edu.ng',
                        ],
                        'earliestStartTime' => '2026-12-11T09:00:00Z',
                        'latestEndTime' => '2026-12-11T09:45:00Z',
                    ],
                ],
            ], 200),
            'https://meet.googleapis.com/v2/conferenceRecords*' => Http::response([
                'conferenceRecords' => [
                    ['name' => 'conferenceRecords/conf_001'],
                ],
            ], 200),
        ]);

        $service = app(GoogleMeetService::class);
        $result = $service->syncParticipants($lectureSession);

        $this->assertSame(1, $result['synced']);
        $this->assertSame(1, $result['matched_students']);
        $this->assertFalse($result['restricted']);

        $attendance = VirtualClassAttendance::where('course_lecture_session_id', $lectureSession->id)
            ->where('student_id', $this->enrolledStudent->id)
            ->first();

        $this->assertNotNull($attendance);
        $this->assertSame(45, $attendance->duration_minutes);
        $this->assertSame('google_meet_api', $attendance->source);

        $this->assertTrue(
            StudentCourseAttendance::where('course_lecture_session_id', $lectureSession->id)
                ->where('student_id', $this->enrolledStudent->id)
                ->where('status', AttendanceStatus::PRESENT)
                ->exists()
        );
    }

    public function test_lecturer_cannot_schedule_virtual_class_outside_daytime_hours(): void
    {
        // Night class (18:00 - 20:00) is rejected
        $this->actingAs($this->lecturerUser)
            ->post(route('admin.teaching.courses.virtual_classes.store', $this->course->id), [
                'topic' => 'Night Class',
                'lecture_date' => now()->toDateString(),
                'start_time' => '18:00',
                'end_time' => '20:00',
            ])
            ->assertSessionHasErrors(['start_time', 'end_time']);

        // Early morning before 07:30 is rejected
        $this->actingAs($this->lecturerUser)
            ->post(route('admin.teaching.courses.virtual_classes.store', $this->course->id), [
                'topic' => 'Too Early',
                'lecture_date' => now()->toDateString(),
                'start_time' => '06:30',
                'end_time' => '08:30',
            ])
            ->assertSessionHasErrors(['start_time']);
    }

    public function test_manage_virtual_classes_permission_allows_filtering_and_viewing_attendance(): void
    {
        $lectureSession = CourseLectureSession::create([
            'course_id' => $this->course->id,
            'session_id' => $this->session->id,
            'lecture_date' => now()->toDateString(),
            'is_virtual' => true,
            'topic' => 'Admin Monitored Lecture',
            'start_time' => '09:00',
            'end_time' => '11:00',
            'meeting_url' => 'https://meet.google.com/admin-view-789',
            'recorded_by' => $this->lecturerUser->id,
        ]);

        // Lecturer without manage_virtual_classes gets 403
        $this->actingAs($this->lecturerUser)
            ->get(route('admin.virtual_classes.index'))
            ->assertStatus(403);

        $manager = User::create([
            'name' => 'Virtual Class Coordinator',
            'email' => 'vc-manager@miu.edu.ng',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $manager->givePermissionTo(['access_admin_dashboard', 'manage_virtual_classes']);

        $this->actingAs($manager)
            ->get(route('admin.virtual_classes.index', [
                'session_id' => $this->session->id,
                'faculty_id' => $this->course->department->faculty_id,
                'department_id' => $this->course->department_id,
                'search' => 'CSC 301',
            ]))
            ->assertOk();

        $this->actingAs($manager)
            ->getJson(route('admin.virtual_classes.attendance', $lectureSession->id))
            ->assertOk()
            ->assertJsonPath('session.id', $lectureSession->id);
    }
}
