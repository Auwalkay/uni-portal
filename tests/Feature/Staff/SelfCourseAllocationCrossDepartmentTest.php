<?php

namespace Tests\Feature\Staff;

use App\Models\Course;
use App\Models\CourseAllocationRequest;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Staff;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SelfCourseAllocationCrossDepartmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_lecturer_can_see_and_request_courses_outside_their_department(): void
    {
        Permission::firstOrCreate(['name' => 'access_admin_dashboard', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view_results', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'lecturer', 'guard_name' => 'web']);

        SystemSetting::set('enable_lecturer_self_course_allocation', '1');

        $session = Session::create([
            'name' => '2026/2027',
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(10),
            'is_current' => true,
        ]);

        Semester::create([
            'session_id' => $session->id,
            'name' => 'First Semester',
            'is_current' => true,
        ]);

        $faculty = Faculty::create(['name' => 'Management Sciences', 'code' => 'MGT']);
        $entDept = Department::create(['faculty_id' => $faculty->id, 'name' => 'Entrepreneurship', 'code' => 'ENT']);
        $accDept = Department::create(['faculty_id' => $faculty->id, 'name' => 'Accounting', 'code' => 'ACC']);

        $entCourse = Course::create([
            'department_id' => $entDept->id,
            'code' => 'ENT 121',
            'title' => 'Intro to Entrepreneurship',
            'units' => 3,
            'level' => '100',
            'semester' => '1',
            'is_active' => true,
        ]);

        $accCourse = Course::create([
            'department_id' => $accDept->id,
            'code' => 'ACC 101',
            'title' => 'Financial Accounting I',
            'units' => 3,
            'level' => '100',
            'semester' => '1',
            'is_active' => true,
        ]);

        $lecturer = User::factory()->create();
        $lecturer->assignRole('lecturer');
        $lecturer->givePermissionTo(['access_admin_dashboard', 'view_results']);

        $staff = Staff::create([
            'user_id' => $lecturer->id,
            'department_id' => $entDept->id,
            'staff_number' => 'STF-ENT-01',
            'is_academic' => true,
        ]);

        // Default view shows courses across all departments (ENT + ACC)
        $this->actingAs($lecturer)
            ->get(route('admin.teaching.courses.self_allocation'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Staff/Course/Allocation')
                ->where('filters.department_id', 'all')
                ->has('courses.data', 2)
            );

        // Lecturer can filter explicitly to another department (ACC)
        $this->actingAs($lecturer)
            ->get(route('admin.teaching.courses.self_allocation', ['department_id' => $accDept->id]))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->has('courses.data', 1)
                ->where('courses.data.0.id', $accCourse->id)
            );

        // Lecturer can request the ACC course outside their ENT department
        $this->actingAs($lecturer)
            ->post(route('admin.teaching.courses.self_allocation.store'), [
                'course_id' => $accCourse->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('course_allocation_requests', [
            'staff_id' => $staff->id,
            'course_id' => $accCourse->id,
            'session_id' => $session->id,
            'status' => 'pending',
        ]);
    }
}
