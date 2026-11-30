<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Faculty;
use App\Models\Semester;
use App\Models\Session;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExamScheduleImportExerciseTest extends TestCase
{
    use RefreshDatabase;

    public function test_importing_exam_timetable_with_exam_id_attaches_schedules_to_exercise(): void
    {
        Permission::firstOrCreate(['name' => 'access_admin_dashboard', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage_exams', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'create_exams', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo(['access_admin_dashboard', 'manage_exams', 'create_exams']);

        $session = Session::create([
            'name' => '2026/2027',
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(10),
            'is_current' => true,
        ]);

        $semester = Semester::create([
            'session_id' => $session->id,
            'name' => 'First Semester',
            'is_current' => true,
        ]);

        $faculty = Faculty::create(['name' => 'Science', 'code' => 'SCI']);
        $dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'Computer Science', 'code' => 'CSC']);
        $course = Course::create([
            'department_id' => $dept->id,
            'code' => 'CSC 201',
            'title' => 'Programming I',
            'units' => 3,
            'level' => '200',
            'semester' => '1',
        ]);

        $exam = Exam::create([
            'reference_id' => 'EXM-IMP01',
            'title' => '2026/2027 First Semester Exams',
            'session_id' => $session->id,
            'semester_id' => $semester->id,
            'is_published' => false,
            'docket_printing_enabled' => false,
            'created_by' => $admin->id,
        ]);

        $csv = "course_code,exam_date,start_time,end_time,venue,exam_type,max_capacity\n"
            . "CSC 201,2026-12-15,09:00,12:00,Hall A,FINAL,150\n";

        $file = UploadedFile::fake()->createWithContent('timetable.csv', $csv);

        $this->actingAs($admin)
            ->post(route('admin.exams.import'), [
                'exam_id' => $exam->id,
                'file' => $file,
            ])
            ->assertRedirect();

        $schedule = ExamSchedule::where('course_id', $course->id)->first();
        $this->assertNotNull($schedule);
        $this->assertSame($exam->id, $schedule->exam_id);
        $this->assertSame($session->id, $schedule->session_id);
        $this->assertSame($semester->id, $schedule->semester_id);
    }
}
