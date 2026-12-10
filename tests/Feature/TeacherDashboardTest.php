<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TeacherDashboardTest extends TestCase
{
    use RefreshDatabase;

    private AcademicSession $session;
    private SchoolClass $activeClass;
    private SchoolClass $deletedClass;
    private Teacher $teacher;
    private User $teacherUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->session = AcademicSession::create([
            'name' => '2026-2027',
            'start_date' => now()->startOfYear(),
            'end_date' => now()->endOfYear(),
            'is_active' => true,
        ]);

        $this->activeClass = SchoolClass::create([
            'name' => 'Grade 5',
            'code' => 'G5',
            'level' => 5,
            'is_active' => true,
        ]);

        $this->deletedClass = SchoolClass::create([
            'name' => 'Grade 9',
            'code' => 'G9',
            'level' => 9,
            'is_active' => true,
        ]);
        $this->deletedClass->delete(); // soft-delete the class

        $this->teacherUser = User::factory()->create();
        $this->teacherUser->assignRole(Role::findOrCreate(RoleEnum::Teacher->value, 'web'));

        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'employee_code' => 'EMP-' . $this->teacherUser->id,
        ]);
    }

    public function test_active_class_assignments_appear_on_teacher_dashboard_with_class_name(): void
    {
        TeacherSubjectAssignment::create([
            'teacher_id' => $this->teacher->id,
            'academic_session_id' => $this->session->id,
            'school_class_id' => $this->activeClass->id,
            'start_time' => '08:00',
            'end_time' => '09:00',
            'days_of_week' => [1],
        ]);

        $this->actingAs($this->teacherUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('dashboardType', 'teacher')
                ->has('assignments', 1)
                ->where('assignments.0.schoolClass.id', $this->activeClass->id)
                ->where('assignments.0.schoolClass.name', 'Grade 5')
            );
    }

    public function test_soft_deleted_class_assignments_are_excluded_from_teacher_dashboard(): void
    {
        // Assignment to active class
        TeacherSubjectAssignment::create([
            'teacher_id' => $this->teacher->id,
            'academic_session_id' => $this->session->id,
            'school_class_id' => $this->activeClass->id,
            'start_time' => '08:00',
            'end_time' => '09:00',
            'days_of_week' => [1],
        ]);

        // Assignment to soft-deleted class — should not appear
        TeacherSubjectAssignment::create([
            'teacher_id' => $this->teacher->id,
            'academic_session_id' => $this->session->id,
            'school_class_id' => $this->deletedClass->id,
            'start_time' => '10:00',
            'end_time' => '11:00',
            'days_of_week' => [2],
        ]);

        $this->actingAs($this->teacherUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('dashboardType', 'teacher')
                ->has('assignments', 1)
                ->where('assignments.0.schoolClass.id', $this->activeClass->id)
                ->where('assignments.0.schoolClass.name', 'Grade 5')
                ->missing('assignments.1')
            );
    }

    public function test_teacher_without_assignments_sees_empty_class_assignments(): void
    {
        $this->actingAs($this->teacherUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('dashboardType', 'teacher')
                ->has('assignments', 0)
            );
    }

    public function test_teacher_sees_only_own_assignments_on_dashboard(): void
    {
        $otherTeacher = User::factory()->create();
        $otherTeacher->assignRole(Role::findOrCreate(RoleEnum::Teacher->value, 'web'));
        $otherTeacherRecord = Teacher::create([
            'user_id' => $otherTeacher->id,
            'employee_code' => 'EMP-' . $otherTeacher->id,
        ]);

        // Assignment for the current teacher
        TeacherSubjectAssignment::create([
            'teacher_id' => $this->teacher->id,
            'academic_session_id' => $this->session->id,
            'school_class_id' => $this->activeClass->id,
            'start_time' => '08:00',
            'end_time' => '09:00',
            'days_of_week' => [1],
        ]);

        // Assignment for another teacher — should not appear
        TeacherSubjectAssignment::create([
            'teacher_id' => $otherTeacherRecord->id,
            'academic_session_id' => $this->session->id,
            'school_class_id' => $this->activeClass->id,
            'start_time' => '10:00',
            'end_time' => '11:00',
            'days_of_week' => [2],
        ]);

        $this->actingAs($this->teacherUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('dashboardType', 'teacher')
                ->has('assignments', 1)
                ->where('assignments.0.schoolClass.name', 'Grade 5')
            );
    }
}