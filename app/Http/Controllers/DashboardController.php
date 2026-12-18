<?php

namespace App\Http\Controllers;

use App\Enums\AssignmentStatusEnum;
use App\Enums\InvoiceStatusEnum;
use App\Enums\RoleEnum;
use App\Enums\TestStatusEnum;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\ClassNote;
use App\Models\FeeInvoice;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentParent;
use App\Models\Teacher;
use App\Models\TeacherAssignmentLog;
use App\Models\TeacherSubjectAssignment;
use App\Models\Message;
use App\Models\TestResult;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        if ($user->hasRole(RoleEnum::Parent->value)) {
            return $this->parentDashboard($user);
        }

        if ($user->hasRole(RoleEnum::Student->value)) {
            return $this->studentDashboard($user);
        }

        if ($user->hasRole(RoleEnum::Teacher->value)) {
            return $this->teacherDashboard($user);
        }

        if ($user->hasAnyRole(RoleEnum::staffRoles())) {
            return $this->staffDashboard($user);
        }

        return $this->defaultDashboard($user);
    }

    private function defaultDashboard(User $user): Response
    {
        return Inertia::render('Dashboard', [
            'dashboardType' => 'empty',
        ]);
    }

    private function staffDashboard(User $user): Response
    {
        $activeSession = AcademicSession::active()->first()
            ?? AcademicSession::latest('start_date')->first();

        $stats = [
            'students' => Student::count(),
            'teachers' => Teacher::where('is_active', true)->count(),
            'parents' => StudentParent::where('is_active', true)->count(),
            'classes' => SchoolClass::where('is_active', true)->count(),
            'active_session' => $activeSession?->name,
        ];

        $enrollmentsByClass = DB::table('student_enrollments')
            ->join('school_classes', 'student_enrollments.school_class_id', '=', 'school_classes.id')
            ->whereNull('student_enrollments.deleted_at')
            ->whereNull('school_classes.deleted_at')
            ->select('school_classes.name as label', DB::raw('count(*) as value'))
            ->groupBy('school_classes.id', 'school_classes.name')
            ->orderBy('school_classes.level')
            ->get();

        $invoiceQuery = FeeInvoice::query()->whereNull('deleted_at');
        $invoiceStatusStats = [
            'paid' => (clone $invoiceQuery)->where('status', InvoiceStatusEnum::Paid->value)->count(),
            'partial' => (clone $invoiceQuery)->where('status', InvoiceStatusEnum::Partial->value)->count(),
            'unpaid' => (clone $invoiceQuery)->where('status', InvoiceStatusEnum::Unpaid->value)->count(),
            'cancelled' => (clone $invoiceQuery)->where('status', InvoiceStatusEnum::Cancelled->value)->count(),
        ];
        $invoiceStatusStats['total'] = array_sum($invoiceStatusStats);

        $invoiceReferences = (clone $invoiceQuery)
            ->with(['student.user:id,name', 'feeStructure:id,name'])
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->limit(8)
            ->get(['id', 'invoice_number', 'status', 'total_amount', 'balance', 'student_id', 'fee_structure_id']);

        // Weekly timetable from class (teacher) assignments.
        $timetable = $this->buildTimetable($activeSession);

        $quickActions = $this->quickActions($user);

        // Unread messages for the current user.
        $unreadMessageCount = Message::where('recipient_id', $user->id)
            ->whereNull('read_at')
            ->whereNull('deleted_at')
            ->count();

        if ($user->can('teacher-parent.chat')) {
            // School-wide parent-teacher conversations (super admin, principal, etc.)
            $parentIds = User::role(RoleEnum::Parent->value)->pluck('id')->toArray();
            $teacherIds = User::role(RoleEnum::Teacher->value)->pluck('id')->toArray();

            $pairs = Message::whereNull('deleted_at')
                ->where(function ($q) use ($parentIds, $teacherIds) {
                    $q->whereIn('sender_id', $parentIds)
                        ->whereIn('recipient_id', $teacherIds);
                })
                ->orWhere(function ($q) use ($parentIds, $teacherIds) {
                    $q->whereIn('sender_id', $teacherIds)
                        ->whereIn('recipient_id', $parentIds);
                })
                ->selectRaw('LEAST(sender_id, recipient_id) as user_one, GREATEST(sender_id, recipient_id) as user_two, MAX(created_at) as last_message_at')
                ->groupBy('user_one', 'user_two')
                ->get();

            $recentConversations = $pairs->map(function ($pair) use ($user, $parentIds, $teacherIds): array {
                $userOne = User::with('roles')->find($pair->user_one);
                $userTwo = User::with('roles')->find($pair->user_two);

                if (!$userOne || !$userTwo) {
                    return [];
                }

                $parent = in_array($userOne->id, $parentIds) ? $userOne : $userTwo;
                $teacher = in_array($userOne->id, $teacherIds) ? $userOne : $userTwo;

                if (!$parent || !$teacher) {
                    return [];
                }

                $lastMessage = Message::between($parent->id, $teacher->id)
                    ->whereNull('deleted_at')
                    ->latest('created_at')
                    ->first();

                return [
                    'user_id' => $teacher->id,
                    'teacher_id' => $teacher->id,
                    'parent_id' => $parent->id,
                    'user_name' => $teacher->name . ' ↔ ' . $parent->name,
                    'user_role' => 'Teacher ↔ Parent',
                    'teacher_name' => $teacher->name,
                    'parent_name' => $parent->name,
                    'last_message' => $lastMessage ? [
                        'body' => $lastMessage->body,
                        'created_at' => $lastMessage->created_at,
                        'is_mine' => $lastMessage->sender_id === $user->id,
                    ] : null,
                    'unread_count' => Message::where('recipient_id', $user->id)
                        ->whereNull('read_at')
                        ->whereNull('deleted_at')
                        ->whereIn('sender_id', [$parent->id, $teacher->id])
                        ->count(),
                ];
            })->filter()->sortByDesc(fn ($c) => $c['last_message']?->created_at ?? '1970-01-01')
             ->values()->all();
        } else {
            // Personal conversations only (teachers, accountants, etc. without chat permission)
            $userIds = Message::where('recipient_id', $user->id)
                ->whereNull('deleted_at')
                ->distinct()
                ->pluck('sender_id')
                ->merge(
                    Message::where('sender_id', $user->id)
                        ->whereNull('deleted_at')
                        ->distinct()
                        ->pluck('recipient_id')
                )->unique();

            $recentConversations = $userIds->map(function ($otherUserId) use ($user): array {
                $otherUser = User::with('teacher')->find($otherUserId);
                if (!$otherUser) {
                    return [];
                }

                $lastMessage = Message::where(function ($q) use ($otherUserId, $user) {
                    $q->where('sender_id', $otherUserId)->where('recipient_id', $user->id);
                })->orWhere(function ($q) use ($otherUserId, $user) {
                    $q->where('sender_id', $user->id)->where('recipient_id', $otherUserId);
                })
                    ->whereNull('deleted_at')
                    ->latest('created_at')
                    ->first();

                return [
                    'user_id' => $otherUserId,
                    'user_name' => $otherUser->name,
                    'user_role' => $otherUser->roles->first()?->name ?? 'User',
                    'last_message' => $lastMessage ? [
                        'body' => $lastMessage->body,
                        'created_at' => $lastMessage->created_at,
                        'is_mine' => $lastMessage->sender_id === $user->id,
                    ] : null,
                    'unread_count' => Message::where('sender_id', $otherUserId)
                        ->where('recipient_id', $user->id)
                        ->whereNull('read_at')
                        ->whereNull('deleted_at')
                        ->count(),
                ];
            })->filter()->sortByDesc(fn ($c) => $c['last_message']?->created_at ?? '1970-01-01')
             ->values()->all();
        }

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'enrollmentsByClass' => $enrollmentsByClass,
            'quickActions' => $quickActions,
            'invoiceStatusStats' => $invoiceStatusStats,
            'invoiceReferences' => $invoiceReferences,
            'timetable' => $timetable,
            'dashboardType' => 'staff',
            'unreadMessageCount' => $unreadMessageCount,
            'recentConversations' => $recentConversations,
        ]);
    }

    private function parentDashboard(User $user): Response
    {
        $parent = StudentParent::where('user_id', $user->id)->first();
        $activeSession = AcademicSession::active()->first();

        $children = collect();
        $invoices = collect();
        $todayAttendance = collect();
        $testResults = collect();
        $recentClassNotes = collect();
        $feeSummary = [
            'total_invoiced' => 0,
            'total_paid' => 0,
            'total_outstanding' => 0,
            'unpaid_count' => 0,
        ];

        if ($parent) {
            $children = $parent->students()
                ->with(['user:id,name', 'enrollments' => function ($q) use ($activeSession): void {
                    $q->with(['schoolClass:id,name', 'academicSession:id,name'])
                        ->where('academic_session_id', $activeSession?->id)
                        ->whereNull('deleted_at')
                        ->latest('enrolled_on');
                }])
                ->whereNull('students.deleted_at')
                ->get();

            $studentIds = $children->pluck('id');

            if ($studentIds->isNotEmpty()) {
                $invoices = FeeInvoice::with(['student.user:id,name', 'feeStructure:id,name', 'academicSession:id,name'])
                    ->whereIn('student_id', $studentIds)
                    ->whereNull('deleted_at')
                    ->orderByDesc('issue_date')
                    ->limit(10)
                    ->get();

                $feeSummary = [
                    'total_invoiced' => (float) FeeInvoice::whereIn('student_id', $studentIds)->whereNull('deleted_at')->sum('total_amount'),
                    'total_paid' => (float) FeeInvoice::whereIn('student_id', $studentIds)->whereNull('deleted_at')->sum('paid_amount'),
                    'total_outstanding' => (float) FeeInvoice::whereIn('student_id', $studentIds)
                        ->whereNull('deleted_at')
                        ->whereNotIn('status', [InvoiceStatusEnum::Paid->value, InvoiceStatusEnum::Cancelled->value])
                        ->sum('balance'),
                    'unpaid_count' => FeeInvoice::whereIn('student_id', $studentIds)
                        ->whereNull('deleted_at')
                        ->whereNotIn('status', [InvoiceStatusEnum::Paid->value, InvoiceStatusEnum::Cancelled->value])
                        ->count(),
                ];

                $todayAttendance = Attendance::with([
                    'student.user:id,name',
                    'schoolClass:id,name',
                    'assignment.teacher.user:id,name',
                ])
                    ->whereIn('student_id', $studentIds)
                    ->whereDate('attendance_date', today()->toDateString())
                    ->orderBy('student_id')
                    ->get();

                // Published test results for the children. Parents do not see
                // "not applicable" entries. Also exclude results where the test
                // has no associated class (school_class_id is null).
                $testResults = TestResult::with([
                    'test:id,title,test_date,school_class_id,total_marks',
                    'test.schoolClass:id,name',
                    'student.user:id,name',
                ])
                    ->whereIn('student_id', $studentIds)
                    ->whereNull('deleted_at')
                    ->where('is_not_applicable', false)
                    ->whereHas('test', function ($q): void {
                        $q->where('status', TestStatusEnum::ResultsPublished->value)
                            ->whereNull('deleted_at');
                    })
                    ->whereHas('test.schoolClass')
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get()
                    ->map(fn (TestResult $result): array => [
                        'id' => $result->id,
                        'test_id' => $result->test_id,
                        'test_title' => $result->test?->title,
                        'test_date' => $result->test?->test_date?->toDateString(),
                        'school_class' => $result->test?->schoolClass?->name,
                        'total_marks' => $result->test?->total_marks !== null ? (float) $result->test->total_marks : null,
                        'student' => $result->student?->user?->name,
                        'marks_obtained' => $result->marks_obtained !== null ? (float) $result->marks_obtained : null,
                        'grade' => $result->grade,
                        'is_absent' => (bool) $result->is_absent,
                        'is_not_applicable' => (bool) $result->is_not_applicable,
                        'remarks' => $result->remarks,
                    ])
                    ->values();

                // Latest class notes for the classes the parent's children are
                // enrolled in (same scope as /class-notes for parents).
                $noteClassIds = DB::table('student_enrollments as se')
                    ->join('parent_student as ps', 'ps.student_id', '=', 'se.student_id')
                    ->where('ps.parent_id', $parent->id)
                    ->whereNull('se.deleted_at')
                    ->pluck('se.school_class_id')
                    ->unique()
                    ->values();

                if ($noteClassIds->isNotEmpty()) {
                    $recentClassNotes = ClassNote::with(['schoolClass:id,name', 'creator:id,name'])
                        ->whereIn('school_class_id', $noteClassIds)
                        ->whereNull('deleted_at')
                        ->latest('id')
                        ->limit(10)
                        ->get()
                        ->map(fn (ClassNote $note): array => [
                            'id' => $note->id,
                            'body' => Str::limit($note->body, 160),
                            'class_name' => $note->schoolClass?->name ?? '—',
                            'created_at' => $note->created_at?->toISOString(),
                            'creator_name' => $note->creator?->name ?? 'Unknown',
                        ]);
                }
            }
        }

        // The weekly timetable covers the classes the children are enrolled in.
        $classIds = $children
            ->flatMap(fn (Student $child) => $child->enrollments)
            ->filter(fn ($enrollment) => $enrollment->school_class_id)
            ->pluck('school_class_id')
            ->unique()
            ->values()
            ->all();

        // Unread messages and recent conversations for the parent
        $unreadMessageCount = 0;
        $recentConversations = [];
        if ($parent) {
            $unreadMessageCount = Message::where('recipient_id', $parent->user->id)
                ->whereNull('read_at')
                ->whereNull('deleted_at')
                ->count();

            $teacherIds = Message::where('recipient_id', $parent->user->id)
                ->whereNull('deleted_at')
                ->distinct()
                ->pluck('sender_id')
                ->merge(
                    Message::where('sender_id', $parent->user->id)
                        ->whereNull('deleted_at')
                        ->distinct()
                        ->pluck('recipient_id')
                )->unique();

            $recentConversations = $teacherIds->map(function ($teacherId) use ($parent): array {
                $teacher = User::with('teacher')->find($teacherId);
                if (!$teacher) return [];

                $lastMessage = Message::where(function ($q) use ($teacherId, $parent) {
                    $q->where('sender_id', $teacherId)->where('recipient_id', $parent->user->id);
                })->orWhere(function ($q) use ($teacherId, $parent) {
                    $q->where('sender_id', $parent->user->id)->where('recipient_id', $teacherId);
                })
                    ->whereNull('deleted_at')
                    ->latest('created_at')
                    ->first();

                return [
                    'teacher_id' => $teacherId,
                    'teacher_name' => $teacher->name,
                    'last_message' => $lastMessage ? [
                        'body' => $lastMessage->body,
                        'created_at' => $lastMessage->created_at,
                        'is_mine' => $lastMessage->sender_id === $parent->user->id,
                    ] : null,
                    'unread_count' => Message::where('sender_id', $teacherId)
                        ->where('recipient_id', $parent->user->id)
                        ->whereNull('read_at')
                        ->whereNull('deleted_at')
                        ->count(),
                ];
            })->filter()->sortByDesc(fn ($c) => $c['last_message']?->created_at ?? '1970-01-01')
             ->values()->all();
        }

        return Inertia::render('Dashboard', [
            'dashboardType' => 'parent',
            'parent' => $parent ? ['id' => $parent->id, 'occupation' => $parent->occupation] : null,
            'children' => $children,
            'invoices' => $invoices,
            'feeSummary' => $feeSummary,
            'todayAttendance' => $todayAttendance,
            'testResults' => $testResults,
            'recentClassNotes' => $recentClassNotes,
            'activeSession' => $activeSession?->name,
            'unreadMessageCount' => $unreadMessageCount,
            'recentConversations' => $recentConversations,
            // No enrolled children means no scope: an empty timetable is safer
            // than falling back to the whole school's assignments.
            'timetable' => $classIds === []
                ? []
                : $this->buildTimetable($activeSession, null, $classIds),
        ]);
    }

    private function studentDashboard(User $user): Response
    {
        $student = Student::where('user_id', $user->id)->first();
        $activeSession = AcademicSession::active()->first();

        $enrollments = collect();
        $invoices = collect();

        if ($student) {
            $enrollments = StudentEnrollment::with(['schoolClass:id,name', 'academicSession:id,name'])
                ->where('student_id', $student->id)
                ->where('academic_session_id', $activeSession?->id)
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->get();

            $invoices = FeeInvoice::with(['feeStructure:id,name'])
                ->where('student_id', $student->id)
                ->whereNull('deleted_at')
                ->orderByDesc('issue_date')
                ->limit(10)
                ->get();
        }

        $classIds = $enrollments
            ->pluck('school_class_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        return Inertia::render('Dashboard', [
            'dashboardType' => 'student',
            'student' => $student ? ['id' => $student->id, 'admission_number' => $student->admission_number] : null,
            'enrollments' => $enrollments,
            'invoices' => $invoices,
            'activeSession' => $activeSession?->name,
            'timetable' => $this->buildTimetable($activeSession, null, $classIds),
        ]);
    }

    private function teacherDashboard(User $user): Response
    {
        $teacher = Teacher::where('user_id', $user->id)->first();
        $activeSession = AcademicSession::active()->first();

        $assignments = collect();
        $stats = [
            'total_assignments' => 0,
            'pending' => 0,
            'started' => 0,
            'completed' => 0,
        ];

        if ($teacher) {
            // Same approach as /classes: query SchoolClass directly so class
            // names come straight from the school_classes table, then eager
            // load the teacher's assignment for each class. This mirrors the
            // /classes index query so class names render identically.
            $classes = SchoolClass::query()
                ->whereNull('deleted_at')
                ->whereHas('teacherSubjectAssignments', function ($q) use ($teacher): void {
                    $q->where('teacher_id', $teacher->id)
                        ->whereNull('deleted_at');
                })
                ->with([
                    'teacherSubjectAssignments' => function ($q) use ($teacher): void {
                        $q->where('teacher_id', $teacher->id)
                            ->whereNull('deleted_at')
                            ->orderBy('school_class_id');
                    },
                ])
                ->orderBy('name')
                ->get();

            $assignments = $classes->flatMap(function (SchoolClass $class) {
                return $class->teacherSubjectAssignments->map(function (TeacherSubjectAssignment $assignment) use ($class) {
                    return array_merge($assignment->toArray(), [
                        'schoolClass' => [
                            'id' => $class->id,
                            'name' => $class->name,
                        ],
                    ]);
                });
            });

            $stats = [
                'total_assignments' => $assignments->count(),
                'pending' => $assignments->where('status', AssignmentStatusEnum::Pending)->count(),
                'started' => $assignments->where('status', AssignmentStatusEnum::Started)->count(),
                'completed' => $assignments->where('status', AssignmentStatusEnum::Completed)->count(),
            ];
        }

        $timetable = $teacher
            ? $this->buildTimetable($activeSession, $teacher->id)
            : [];

        return Inertia::render('Dashboard', [
            'dashboardType' => 'teacher',
            'teacher' => $teacher ? ['id' => $teacher->id, 'employee_code' => $teacher->employee_code] : null,
            'assignments' => $assignments,
            'assignmentStats' => $stats,
            'activeSession' => $activeSession?->name,
            'timetable' => $timetable,
        ]);
    }

    public function startAssignment(Request $request, TeacherSubjectAssignment $assignment)
    {
        $assignment->update([
            'status' => AssignmentStatusEnum::Started,
            'started_at' => now(),
        ]);

        $this->logAssignmentEvent($assignment, 'started', $request->user());

        ActivityLogService::custom('Teacher Assignments', 'started', "Started assignment: {$assignment->schoolClass?->name}");

        return redirect()->back()->with('success', 'Class marked as started.');
    }

    public function completeAssignment(Request $request, TeacherSubjectAssignment $assignment)
    {
        $assignment->update([
            'status' => AssignmentStatusEnum::Completed,
            'completed_at' => now(),
        ]);

        $this->logAssignmentEvent($assignment, 'completed', $request->user());

        ActivityLogService::custom('Teacher Assignments', 'completed', "Completed assignment: {$assignment->schoolClass?->name}");

        return redirect()->back()->with('success', 'Class marked as completed.');
    }

    public function resetAssignment(Request $request, TeacherSubjectAssignment $assignment)
    {
        $assignment->update([
            'status' => AssignmentStatusEnum::Pending,
            'started_at' => null,
            'completed_at' => null,
        ]);

        $this->logAssignmentEvent($assignment, 'reset', $request->user());

        ActivityLogService::custom('Teacher Assignments', 'reset', "Reset assignment: {$assignment->schoolClass?->name}");

        return redirect()->back()->with('success', 'Assignment reset to pending.');
    }

    private function logAssignmentEvent(TeacherSubjectAssignment $assignment, string $action, User $user): void
    {
        TeacherAssignmentLog::create([
            'teacher_subject_assignment_id' => $assignment->id,
            'teacher_id' => $assignment->teacher_id,
            'academic_session_id' => $assignment->academic_session_id,
            'school_class_id' => $assignment->school_class_id,
            'action' => $action,
            'log_date' => today(),
            'occurred_at' => now(),
            'created_by' => $user->id,
        ]);
    }

    /**
     * Build the weekly timetable entries.
     *
     * @param  array<int, int>  $classIds  restrict the timetable to these classes
     */
    private function buildTimetable(?AcademicSession $activeSession, ?int $teacherId = null, array $classIds = []): array
    {
        $timetableDays = [
            1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday',
            4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
        ];

        $query = TeacherSubjectAssignment::query()
            ->with(['teacher.user:id,name', 'schoolClass:id,name'])
            ->whereNull('deleted_at')
            // Only classes that still exist may appear on the timetable:
            // deleting a class soft-deletes just the class row, so its
            // assignments have to be skipped here (whereHas applies the
            // SoftDeletes scope of SchoolClass automatically).
            ->whereHas('schoolClass')
            ->orderBy('start_time');

        if ($teacherId !== null) {
            $query->where('teacher_id', $teacherId);
        }

        if ($classIds !== []) {
            $query->whereIn('school_class_id', $classIds);
        }

        return $query->get()
            ->flatMap(function (TeacherSubjectAssignment $assignment) use ($timetableDays): array {
                // One timetable entry per selected day; assignments without days become "Unscheduled".
                $days = collect($assignment->days_of_week ?? [])
                    ->filter(fn ($day) => is_numeric($day) && $day >= 1 && $day <= 7)
                    ->map(fn ($day) => (int) $day)
                    ->unique()
                    ->values();

                if ($days->isEmpty()) {
                    $days = collect([0]);
                }

                return $days->map(fn (int $day): array => [
                    'id' => $assignment->id,
                    'key' => $assignment->id.'-'.$day,
                    'day' => $day,
                    'day_label' => $timetableDays[$day] ?? 'Unscheduled',
                    'start_time' => $assignment->start_time?->format('H:i'),
                    'end_time' => $assignment->end_time?->format('H:i'),
                    'teacher' => $assignment->teacher?->user?->name,
                    'class' => $assignment->schoolClass?->name,
                ])->all();
            })
            ->sortBy(fn (array $entry): int => $entry['day'])
            ->values()
            ->all();
    }

    private function quickActions(User $user): array
    {
        $actions = [];

        if ($user->can('students.create')) {
            $actions[] = ['label' => 'Admit Student', 'route' => 'students.create', 'icon' => 'UserPlus'];
        }

        if ($user->can('teachers.create')) {
            $actions[] = ['label' => 'Add Teacher', 'route' => 'teachers.create', 'icon' => 'GraduationCap'];
        }

        if ($user->can('parents.create')) {
            $actions[] = ['label' => 'Add Parent', 'route' => 'parents.create', 'icon' => 'Users'];
        }

        if ($user->can('classes.create')) {
            $actions[] = ['label' => 'New Class', 'route' => 'classes.create', 'icon' => 'BookOpen'];
        }

        if ($user->can('school-settings.update')) {
            $actions[] = ['label' => 'School Settings', 'route' => 'school-settings.edit', 'icon' => 'Settings'];
        }

        if ($user->can('academic-sessions.create')) {
            $actions[] = ['label' => 'Category Session', 'route' => 'academic-sessions.create', 'icon' => 'Calendar'];
        }

        return $actions;
    }
}
