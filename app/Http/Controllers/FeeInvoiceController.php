<?php

namespace App\Http\Controllers;

use App\Enums\RoleEnum;
use App\Http\Requests\FeeInvoice\BulkGenerateRequest;
use App\Http\Requests\FeeInvoice\StoreRequest;
use App\Http\Requests\FeeInvoice\UpdateRequest;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\Student;
use App\Models\StudentParent;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\FeeInvoiceService;
use App\Services\SchoolSettingsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FeeInvoiceController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(FeeInvoice::class, 'fee_invoice');
    }

    public function index(Request $request): Response
    {
        $invoices = FeeInvoice::query()
            ->with(['student.user', 'academicSession', 'schoolClass', 'feeStructure'])
            ->when($this->scopedStudentIds($request->user()), function ($query, $studentIds): void {
                $query->whereIn('student_id', $studentIds);
            })
            ->when($request->search, function ($query, $search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('student.user', function ($sq) use ($search): void {
                            $sq->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request->status, function ($query, $status): void {
                $query->where('status', $status);
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Fee/Invoice/Index', [
            'invoices' => $invoices,
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    /**
     * Return the student IDs the current user is allowed to view invoices for.
     * Parents are scoped to their children; students to themselves.
     * Returns null for staff roles (no scoping — they see everything).
     */
    private function scopedStudentIds(User $user): ?Collection
    {
        if ($user->hasRole(RoleEnum::Parent->value)) {
            $parent = StudentParent::where('user_id', $user->id)->first();

            return $parent?->students()->pluck('students.id') ?? collect();
        }

        if ($user->hasRole(RoleEnum::Student->value)) {
            $student = Student::where('user_id', $user->id)->first();

            return $student ? collect([$student->id]) : collect();
        }

        return null;
    }

    public function create(): Response
    {
        return Inertia::render('Fee/Invoice/Form', [
            // `keywords` lets the searchable student picker match on the student
            // name as well as the admission number shown in the label.
            'students' => Student::with('user:id,name')->whereNull('deleted_at')->orderBy('admission_number')->get()
                ->map(fn (Student $student) => [
                    'value' => $student->id,
                    'label' => ($student->user?->name ?? 'Unknown').' ('.$student->admission_number.')',
                    'keywords' => trim(($student->user?->name ?? '').' '.$student->admission_number),
                ]),
            'feeStructures' => FeeStructure::with(['academicSession:id,name', 'schoolClass:id,name'])
                ->where('is_active', true)
                ->get(['id', 'name', 'academic_session_id', 'school_class_id', 'amount']),
        ]);
    }

    public function store(StoreRequest $request, FeeInvoiceService $service): RedirectResponse
    {
        $validated = $request->validated();
        $concession = is_array($validated['concession'] ?? null)
            && $validated['concession'] !== []
            ? $validated['concession']
            : null;

        $feeStructureIds = array_map('intval', $validated['fee_structure_ids'] ?? []);
        $customAmount = $validated['custom_amount'] ?? null;

        // A custom amount charges the typed value with no fee structure linked
        // (StoreRequest keeps custom_amount and fee_structure_ids mutually
        // exclusive). A single selection keeps the legacy single-structure
        // invoice (fee_structure_id set). Multiple selections produce ONE
        // combined invoice whose total is the sum of the structures — the
        // submitted concession (percentage of total or flat amount capped at
        // the total) is recorded once against that invoice, matching the form
        // preview.
        if ($customAmount !== null) {
            $service->createCustomInvoice([
                'student_id' => $validated['student_id'],
                'custom_amount' => $customAmount,
                'issue_date' => $validated['issue_date'],
                'due_date' => $validated['due_date'],
                'concession' => $concession,
            ]);
        } elseif (count($feeStructureIds) === 1) {
            $service->createInvoice([
                'student_id' => $validated['student_id'],
                'fee_structure_id' => $feeStructureIds[0],
                'issue_date' => $validated['issue_date'],
                'due_date' => $validated['due_date'],
                'concession' => $concession,
            ]);
        } else {
            $service->createCombinedInvoice([
                'student_id' => $validated['student_id'],
                'issue_date' => $validated['issue_date'],
                'due_date' => $validated['due_date'],
                'concession' => $concession,
            ], $feeStructureIds);
        }

        ActivityLogService::custom('Fee Invoices', 'created', 'Created invoice');

        if (is_array($request->input('concession')) && $request->input('concession') !== []) {
            ActivityLogService::custom('Fee Concessions', 'created', 'Created a concession while creating an invoice');
        }

        return redirect()->route('fee-invoices.index')
            ->with('success', 'Invoice created successfully.');
    }

    public function show(FeeInvoice $feeInvoice): Response
    {
        $feeInvoice->load(['student.user', 'academicSession', 'schoolClass', 'feeStructure', 'feeStructures', 'payments' => function ($q): void {
            $q->latest();
        }, 'concessions' => function ($q): void {
            $q->whereNull('deleted_at')->latest();
        }]);

        return Inertia::render('Fee/Invoice/Show', [
            'invoice' => $feeInvoice,
        ]);
    }

    public function edit(FeeInvoice $feeInvoice): Response
    {
        $feeInvoice->load(['student.user', 'academicSession', 'schoolClass', 'feeStructure', 'feeStructures']);

        return Inertia::render('Fee/Invoice/Form', [
            'invoice' => $feeInvoice,
        ]);
    }

    public function update(UpdateRequest $request, FeeInvoice $feeInvoice, FeeInvoiceService $service): RedirectResponse
    {
        $service->updateInvoice($feeInvoice, $request->validated());

        ActivityLogService::custom('Fee Invoices', 'updated', "Updated invoice: {$feeInvoice->invoice_number}");

        return redirect()->route('fee-invoices.show', $feeInvoice)
            ->with('success', 'Invoice updated successfully.');
    }

    public function bulkGenerate(BulkGenerateRequest $request, FeeInvoiceService $service): RedirectResponse
    {
        $count = $service->bulkGenerate(
            $request->input('fee_structure_id'),
            $request->input('issue_date'),
            $request->input('due_date'),
        );

        ActivityLogService::custom('Fee Invoices', 'created', "Bulk generated {$count} invoice(s)");

        return redirect()->route('fee-invoices.index')
            ->with('success', "{$count} invoice(s) generated successfully.");
    }

    public function cancel(FeeInvoice $feeInvoice, FeeInvoiceService $service): RedirectResponse
    {
        $service->cancelInvoice($feeInvoice);

        ActivityLogService::custom('Fee Invoices', 'cancelled', "Cancelled invoice: {$feeInvoice->invoice_number}");

        return redirect()->route('fee-invoices.index')
            ->with('success', 'Invoice cancelled successfully.');
    }

    public function destroy(FeeInvoice $feeInvoice): RedirectResponse
    {
        $feeInvoice->payments()->delete();
        $feeInvoice->delete();

        ActivityLogService::custom('Fee Invoices', 'deleted', "Deleted invoice: {$feeInvoice->invoice_number}");

        return redirect()->route('fee-invoices.index')
            ->with('success', 'Invoice deleted successfully.');
    }

    public function downloadPdf(FeeInvoice $feeInvoice, SchoolSettingsService $settingsService): \Illuminate\Http\Response
    {
        $pdf = Pdf::loadView('pdf.fee-invoice', $this->invoiceViewData($feeInvoice, $settingsService));

        return $pdf->download("invoice-{$feeInvoice->invoice_number}.pdf");
    }

    /**
     * Download a CSV of all invoices the current user may view ("fee-invoices.download-all").
     * Parents/students are scoped to their own invoices; staff see everything.
     * Uses only native PHP fputcsv — no third-party library required.
     */
    public function downloadAllCsv(Request $request): StreamedResponse
    {
        $this->authorize('fee-invoices.view');

        $invoices = FeeInvoice::query()
            ->with(['student.user'])
            ->when($this->scopedStudentIds($request->user()), function ($query, $studentIds): void {
                $query->whereIn('student_id', $studentIds);
            })
            ->when($request->search, function ($query, $search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('student.user', function ($sq) use ($search): void {
                            $sq->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request->status, function ($query, $status): void {
                $query->where('status', $status);
            })
            ->latest()
            ->get();

        $callback = function () use ($invoices): void {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens the file with correct encoding.
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Invoice #', 'Issue Date', 'Student', 'Total', 'Paid', 'Balance', 'Status']);

            foreach ($invoices as $invoice) {
                fputcsv($handle, [
                    $invoice->invoice_number,
                    $invoice->issue_date ? Carbon::parse($invoice->issue_date)->format('Y-m-d') : '—',
                    $invoice->student?->user?->name ?? '—',
                    number_format($invoice->total_amount, 2),
                    number_format($invoice->paid_amount, 2),
                    number_format($invoice->balance, 2),
                    ucfirst($invoice->status),
                ]);
            }

            fclose($handle);
        };

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="fee-invoices.csv"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return new StreamedResponse($callback, 200, $headers);
    }

    /**
     * Printable HTML version of the same invoice. The "Print" action opens this
     * in a new tab, where the browser print dialog opens automatically.
     * Governed by the "fee-invoices.print" permission, which a super admin can
     * grant to any role from /roles.
     */
    public function printInvoice(FeeInvoice $feeInvoice, SchoolSettingsService $settingsService): View
    {
        return view('pdf.fee-invoice', [
            ...$this->invoiceViewData($feeInvoice, $settingsService, 'print'),
            'autoPrint' => true,
        ]);
    }

    /**
     * The shared invoice document data, used by both the PDF download and the
     * printable page so the two can never drift apart.
     *
     * @return array<string, mixed>
     */
    private function invoiceViewData(FeeInvoice $feeInvoice, SchoolSettingsService $settingsService, string $ability = 'view'): array
    {
        $this->authorize($ability, $feeInvoice);

        $feeInvoice->load(['student.user', 'academicSession', 'schoolClass', 'feeStructure', 'feeStructures', 'payments' => function ($q): void {
            $q->latest();
        }, 'concessions' => function ($q): void {
            $q->whereNull('deleted_at')->latest();
        }]);

        $school = $settingsService->get();

        $logoBase64 = null;
        $media = $school->getFirstMedia($school::LOGO_COLLECTION);
        if ($media && file_exists($media->getPath())) {
            $logoBase64 = 'data:'.$media->mime_type.';base64,'.base64_encode(file_get_contents($media->getPath()));
        }

        return [
            'invoice' => $feeInvoice,
            'school' => $school,
            'logoBase64' => $logoBase64,
        ];
    }
}
