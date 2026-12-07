<?php

namespace App\Http\Controllers;

use App\Enums\TestStatusEnum;
use App\Http\Requests\Student\StoreRequest;
use App\Http\Requests\Student\UpdateRequest;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\TestResult;
use App\Services\ActivityLogService;
use App\Services\SchoolSettingsService;
use App\Services\StudentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function __construct(private readonly StudentService $students) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Student::class);

        // Only the user relation is needed on the index — enrollment details
        // (class, session) belong to the student's show/edit pages.
        $query = Student::query()
            ->with('user')
            ->with(['parents' => function ($q): void {
                $q->with('user:id,name,email,phone')->orderBy('id');
            }]);

        if ($request->search) {
            $query->whereHas('user', function ($q) use ($request): void {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('email', 'like', "%{$request->search}%");
            })
                ->orWhere('admission_number', 'like', "%{$request->search}%");
        }

        $students = $query->orderBy('admission_number', 'desc')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Student/Index', [
            'students' => $students,
            'filters' => $request->only(['search']),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Student::class);

        return $this->renderForm();
    }

    public function store(StoreRequest $request): RedirectResponse
    {
        $student = $this->students->create($request->validated());

        ActivityLogService::created('Students', $student, "Admitted student: {$student->user->name} ({$student->admission_number})");

        return redirect()->route('students.index')
            ->with('success', 'Student admitted successfully.');
    }

    public function edit(Student $student): Response
    {
        $this->authorize('update', $student);
        $student->load(['user', 'enrollments.academicSession', 'enrollments.schoolClass']);

        return $this->renderForm($student);
    }

    public function show(Student $student): Response
    {
        $this->authorize('view', $student);

        $student->load(['user', 'enrollments.academicSession', 'enrollments.schoolClass']);

        $parents = $student->parents()
            ->with('user:id,name,email,phone')
            ->get()
            ->map(fn ($parent) => [
                'id' => $parent->id,
                'name' => $parent->user?->name,
                'email' => $parent->user?->email,
                'phone' => $parent->user?->phone,
                'occupation' => $parent->occupation,
                'cnic' => $parent->cnic,
                'emergency_contact' => $parent->emergency_contact,
                'address' => $parent->address,
                'is_active' => $parent->is_active,
                'guardian_type' => $parent->pivot->guardian_type,
                'is_primary_contact' => $parent->pivot->is_primary_contact,
            ]);

        return Inertia::render('Student/Show', [
            'student' => [
                'id' => $student->id,
                'admission_number' => $student->admission_number,
                'name' => $student->user?->name,
                'email' => $student->user?->email,
                'phone' => $student->user?->phone,
                'date_of_birth' => $student->date_of_birth?->format('Y-m-d'),
                'gender' => $student->gender,
                'address' => $student->address,
                'is_active' => $student->is_active,
                'current_class' => $student->enrollments->isNotEmpty() ? [
                    'class' => $student->enrollments
                        ->map(fn ($enrollment) => $enrollment->schoolClass?->name)
                        ->filter()
                        ->unique()
                        ->implode(', '),
                    'session' => $student->enrollments
                        ->map(fn ($enrollment) => $enrollment->academicSession?->name)
                        ->filter()
                        ->unique()
                        ->implode(', '),
                ] : null,
            ],
            'parents' => $parents,
        ]);
    }

    public function update(UpdateRequest $request, Student $student): RedirectResponse
    {
        $this->students->update($student, $request->validated());

        ActivityLogService::updated('Students', $student, "Updated student: {$student->user->name} ({$student->admission_number})");

        return redirect()->route('students.index')
            ->with('success', 'Student updated successfully.');
    }

    // public function destroy(Student $student): \Illuminate\Http\RedirectResponse
    // {
    //     $this->authorize('delete', $student);

    //     ActivityLogService::deleted('Students', $student, "Deleted student: {$student->user->name ?? 'unknown' } ({$student->admission_number})");

    //     $student->delete();
    //     $student->user->update(['is_active' => false]);

    //     return redirect()->route('students.index')
    //         ->with('success', 'Student deleted successfully.');
    // }

    public function destroy(Student $student): RedirectResponse
    {
        $this->authorize('delete', $student);

        $user = $student->user;
        $name = $user?->name ?? 'unknown';

        ActivityLogService::deleted(
            'Students',
            $student,
            "Deleted student: {$name} ({$student->admission_number})"
        );

        $student->delete();

        if ($user) {
            $user->update(['is_active' => false]);
        }

        return redirect()->route('students.index')
            ->with('success', 'Student deleted successfully.');
    }

    public function toggleActive(Student $student): RedirectResponse
    {
        $this->authorize('update', $student);

        $student->update(['is_active' => ! $student->is_active]);
        $student->user->update(['is_active' => $student->is_active]);

        $this->syncParentActiveStatus($student);

        $status = $student->is_active ? 'activated' : 'deactivated';
        ActivityLogService::custom('Students', 'updated', "{$status} student: {$student->user->name} ({$student->admission_number})");

        return redirect()->back()
            ->with('success', "Student {$status} successfully.");
    }

    /**
     * Sync parent active status based on their children's active status.
     * - When a student is deactivated, deactivate the parent only if ALL their students are inactive.
     * - When a student is activated, re-activate the parent.
     */
    private function syncParentActiveStatus(Student $student): void
    {
        $student->load('parents.user');

        foreach ($student->parents as $parent) {
            if (! $parent->user) {
                continue;
            }

            $allStudentsInactive = $parent->students()
                ->whereNull('students.deleted_at')
                ->where('is_active', true)
                ->doesntExist();

            $parent->update(['is_active' => ! $allStudentsInactive]);
            $parent->user->update(['is_active' => ! $allStudentsInactive]);
        }
    }

    public function downloadPdf(Student $student, SchoolSettingsService $settingsService): \Illuminate\Http\Response
    {
        $this->authorize('view', $student);

        $student->load([
            'user',
            'enrollments.academicSession',
            'enrollments.schoolClass',
            'parents.user:id,name,email,phone',
            'invoices.academicSession:id,name',
            'invoices.schoolClass:id,name',
            'invoices.feeStructure:id,name',
            'invoices.payments',
        ]);

        $school = $settingsService->get();

        // Test results for this student. Results marked "not applicable" are
        // left out of the record (same rule as the parent's "Recent Test
        // Results" section).
        $testResults = TestResult::with([
            'test:id,title,test_type,test_date,total_marks,school_class_id',
            'test.schoolClass:id,name',
        ])
            ->where('student_id', $student->id)
            ->whereNull('deleted_at')
            ->where('is_not_applicable', false)
            ->whereHas('test', function ($q): void {
                $q->whereNull('deleted_at')
                    ->whereIn('status', [
                        TestStatusEnum::Conducted->value,
                        TestStatusEnum::ResultsPublished->value,
                    ]);
            })
            ->get()
            ->sortByDesc(fn (TestResult $result): int => $result->test?->test_date?->timestamp ?? 0)
            ->values();

        $logoBase64 = null;
        $media = $school->getFirstMedia($school::LOGO_COLLECTION);
        if ($media && file_exists($media->getPath())) {
            $logoBase64 = 'data:'.$media->mime_type.';base64,'.base64_encode(file_get_contents($media->getPath()));
        }

        $pdf = Pdf::loadView('pdf.student-record', [
            'student' => $student,
            'school' => $school,
            'logoBase64' => $logoBase64,
            'testResults' => $testResults,
        ]);

        return $pdf->download("student-{$student->admission_number}-{$student->user->name}.pdf");
    }

    private function renderForm(?Student $student = null): Response
    {
        // Class membership is no longer session-scoped: pre-check every
        // class the student belongs to, in any session.
        $selectedClassIds = $student
            ? $student->enrollments
                ->pluck('school_class_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all()
            : [];

        return Inertia::render('Student/Form', [
            'student' => $student,
            // Active classes, plus any inactive class the student is already
            // enrolled in so its checkbox still renders.
            'classes' => SchoolClass::query()
                ->where(function ($query) use ($selectedClassIds): void {
                    $query->where('is_active', true)
                        ->orWhereIn('id', $selectedClassIds);
                })
                ->orderBy('level')
                ->pluck('name', 'id'),
            'selected_class_ids' => $selectedClassIds,
        ]);
    }
}
