<?php

namespace Tests\Feature;

use App\Enums\FeeFrequencyEnum;
use App\Enums\FeeTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Enums\RoleEnum;
use App\Models\AcademicSession;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentParent;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FeeInvoiceCsvTest extends TestCase
{
    use RefreshDatabase;

    private AcademicSession $session;
    private SchoolClass $class;
    private FeeStructure $feeStructure;
    private Student $student;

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

        $this->class = SchoolClass::create([
            'name' => 'Grade 5',
            'code' => 'G5',
            'level' => 5,
            'is_active' => true,
        ]);

        $this->feeStructure = FeeStructure::create([
            'academic_session_id' => $this->session->id,
            'school_class_id' => $this->class->id,
            'name' => '2026-2027 Tuition Fee',
            'fee_type' => FeeTypeEnum::Monthly,
            'amount' => 5000,
            'frequency' => FeeFrequencyEnum::Monthly,
            'is_active' => true,
        ]);

        $this->student = $this->makeStudent('ADM-001', 'Ali Khan');

        FeeInvoice::create([
            'student_id' => $this->student->id,
            'academic_session_id' => $this->session->id,
            'school_class_id' => $this->class->id,
            'fee_structure_id' => $this->feeStructure->id,
            'invoice_number' => 'INV-0001',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'total_amount' => 5000,
            'concession_amount' => 0,
            'paid_amount' => 1000,
            'status' => InvoiceStatusEnum::Partial,
        ]);

        FeeInvoice::create([
            'student_id' => $this->student->id,
            'academic_session_id' => $this->session->id,
            'school_class_id' => $this->class->id,
            'fee_structure_id' => $this->feeStructure->id,
            'invoice_number' => 'INV-0002',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'total_amount' => 3000,
            'concession_amount' => 0,
            'paid_amount' => 0,
            'status' => InvoiceStatusEnum::Unpaid,
        ]);
    }

    public function test_super_admin_can_download_csv_with_data_rows(): void
    {
        $admin = $this->makeSuperAdmin();

        $response = $this->actingAs($admin)->get(route('fee-invoices.csv'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment; filename="fee-invoices.csv"', (string) $response->headers->get('content-disposition'));

        $csv = $response->streamedContent();

        $lines = array_filter(explode("\n", $csv));
        $this->assertGreaterThanOrEqual(3, count($lines), 'CSV should contain a header row plus at least two data rows.');

        $this->assertStringContainsString('INV-0001', $csv);
        $this->assertStringContainsString('INV-0002', $csv);
        $this->assertStringContainsString('Ali Khan', $csv);
        $this->assertStringContainsString('5,000.00', $csv);
        $this->assertStringContainsString('3,000.00', $csv);
    }

    public function test_csv_download_is_not_html_error_page(): void
    {
        $admin = $this->makeSuperAdmin();

        $response = $this->actingAs($admin)->get(route('fee-invoices.csv'));
        $csv = $response->streamedContent();

        $this->assertStringContainsString("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Invoice #', $csv);
        $this->assertStringContainsString('Issue Date', $csv);
        $this->assertStringContainsString('Student', $csv);
        $this->assertStringContainsString('Total', $csv);
        $this->assertStringContainsString('Paid', $csv);
        $this->assertStringContainsString('Balance', $csv);
        $this->assertStringContainsString('Status', $csv);
    }

    public function test_parent_can_only_download_their_own_childs_invoices(): void
    {
        $otherStudent = $this->makeStudent('ADM-002', 'Sara Ahmed');
        FeeInvoice::create([
            'student_id' => $otherStudent->id,
            'academic_session_id' => $this->session->id,
            'school_class_id' => $this->class->id,
            'fee_structure_id' => $this->feeStructure->id,
            'invoice_number' => 'INV-9999',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'total_amount' => 9999,
            'concession_amount' => 0,
            'paid_amount' => 0,
            'status' => InvoiceStatusEnum::Unpaid,
        ]);

        $parent = $this->makeParent($this->student);
        $parent->givePermissionTo('fee-invoices.view');

        $response = $this->actingAs($parent)->get(route('fee-invoices.csv'));
        $response->assertOk();

        $csv = $response->streamedContent();

        $this->assertStringContainsString('INV-0001', $csv);
        $this->assertStringContainsString('INV-0002', $csv);
        $this->assertStringNotContainsString('INV-9999', $csv);
        $this->assertStringNotContainsString('Sara Ahmed', $csv);
    }

    public function test_user_without_view_permission_cannot_download_csv(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate(RoleEnum::Receptionist->value, 'web'));

        $this->actingAs($user)
            ->get(route('fee-invoices.csv'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('fee-invoices.csv'))
            ->assertRedirect(route('login'));
    }

    public function test_csv_permission_is_registered(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->get(route('roles.index'))
            ->assertOk();

        $this->assertTrue(
            Permission::where('name', 'fee-invoices.view')->exists(),
            'fee-invoices.view permission must exist for CSV download authorization.'
        );
    }

    private function makeStudent(string $admissionNumber, string $name): Student
    {
        $user = User::factory()->create(['name' => $name]);

        return Student::create([
            'user_id' => $user->id,
            'admission_number' => $admissionNumber,
            'admission_date' => now()->toDateString(),
        ]);
    }

    private function makeParent(Student $student): User
    {
        $parentUser = User::factory()->create();
        $parentUser->assignRole(Role::findOrCreate(RoleEnum::Parent->value, 'web'));

        $parent = StudentParent::create([
            'user_id' => $parentUser->id,
            'is_active' => true,
        ]);

        $parent->students()->attach($student->id, [
            'guardian_type' => 'Father',
            'is_primary_contact' => true,
        ]);

        return $parentUser;
    }

    private function makeSuperAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate(RoleEnum::SuperAdmin->value, 'web'));

        return $user;
    }
}