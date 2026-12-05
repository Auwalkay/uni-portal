<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ResultPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_results_print_handles_session_names_with_slashes(): void
    {
        Role::firstOrCreate(['name' => 'super_admin']);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $session = Session::create([
            'name' => '2026/2027',
            'academic_stream' => 'UG',
            'calendar_type' => 'semester',
            'start_date' => '2026-09-01',
            'end_date' => '2027-07-31',
            'is_current' => true,
        ]);

        $semester = Semester::create([
            'session_id' => $session->id,
            'name' => 'First',
            'is_current' => true,
        ]);

        $faculty = Faculty::create(['name' => 'Science', 'code' => 'SCI']);
        $dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'Computer Science', 'code' => 'CSC']);
        $prog = Programme::create([
            'department_id' => $dept->id,
            'name' => 'B.Sc Computer Science',
            'type' => 'UG',
            'academic_stream' => 'UG',
            'duration' => 4,
            'is_active' => true,
        ]);

        $course = Course::create([
            'department_id' => $dept->id,
            'code' => 'CSC101',
            'title' => 'Intro to CS',
            'units' => 3,
            'level' => '100',
            'semester' => '1',
        ]);

        $stuUser = User::factory()->create();
        $student = Student::create([
            'user_id' => $stuUser->id,
            'matriculation_number' => 'MIU26001',
            'department_id' => $dept->id,
            'program_id' => $prog->id,
            'current_level' => '100',
            'admitted_session_id' => $session->id,
        ]);

        CourseRegistration::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'session_id' => $session->id,
            'semester_id' => $semester->id,
            'score' => 75,
            'grade' => 'A',
            'grade_point' => 5.0,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.results.print', [
                'course_id' => $course->id,
                'session_id' => $session->id,
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
