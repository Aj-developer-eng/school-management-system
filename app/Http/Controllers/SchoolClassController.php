<?php

namespace App\Http\Controllers;

use App\Http\Requests\SchoolClass\AttachStudentRequest;
use App\Http\Requests\SchoolClass\DestroyNoteRequest;
use App\Http\Requests\SchoolClass\StoreNoteRequest;
use App\Http\Requests\SchoolClass\StoreRequest;
use App\Http\Requests\SchoolClass\UpdateRequest;
use App\Http\Requests\SchoolClass\UploadPapersRequest;
use App\Models\AcademicSession;
use App\Models\ClassNote;
use App\Models\ClassPaper;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentParent;
use App\Enums\RoleEnum;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use App\Services\ActivityLogService;
use App\Services\SchoolSettingsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SchoolClassController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(SchoolClass::class, 'school_class');
    }

    public function index(Request $request): Response
    {
        // Scalar subqueries used to sort classes by their earliest class time
        // so the index table can be displayed time-wise (grouped per slot).
        $earliestStart = '(select min(tsa.start_time)
            from teacher_subject_assignments tsa
            where tsa.school_class_id = school_classes.id
                and tsa.deleted_at is null)';
        $earliestEnd = '(select min(tsa.end_time)
            from teacher_subject_assignments tsa
            where tsa.school_class_id = school_classes.id
                and tsa.deleted_at is null)';

        $classes = SchoolClass::query()
            ->when(
                // Teachers only see classes assigned to them; other roles see all.
                $request->user() !== null && $request->user()->hasRole(RoleEnum::Teacher->value),
                function ($query) use ($request): void {
                    $teacherId = Teacher::where('user_id', $request->user()->id)->value('id');

                    if ($teacherId) {
                        $query->whereHas('teacherSubjectAssignments', function ($q) use ($teacherId): void {
                            $q->where('teacher_id', $teacherId)
                                ->whereNull('deleted_at');
                        });
                    }
                },
            )
            ->when(
                // Parents only see classes their children are enrolled in.
                $request->user() !== null && $request->user()->hasRole(RoleEnum::Parent->value),
                function ($query) use ($request): void {
                    $parent = StudentParent::where('user_id', $request->user()->id)->first();
                    $studentIds = $parent?->students()
                        ->whereNull('students.deleted_at')
                        ->pluck('students.id');

                    if ($studentIds && $studentIds->isNotEmpty()) {
                        $query->whereExists(function ($q) use ($studentIds): void {
                            $q->select(DB::raw(1))
                                ->from('student_enrollments as se')
                                ->whereColumn('se.school_class_id', 'school_classes.id')
                                ->whereIn('se.student_id', $studentIds)
                                ->whereNull('se.deleted_at');
                        });
                    } else {
                        // Parent has no linked children: show no classes.
                        $query->whereRaw('0 = 1');
                    }
                },
            )
            ->with([
                'activeFromSession',
                // The papers list shown in the Papers modal; the files live on
                // the private local disk and are only served by the
                // permission-gated classes.papers.download route.
                'papers:id,school_class_id,original_name,mime_type,size,date_of_upload,created_at',
            ])
            ->select('school_classes.*')
            ->withCount('tests')
            // Notes are only shared with users allowed to read them
            // ("classes.view-notes") or write them ("classes.create-notes"),
            // so the payload never leaks notes to other roles.
            ->when(
                $request->user()?->can('classes.view-notes')
                    || $request->user()?->can('classes.create-notes'),
                fn ($query) => $query->with([
                    'notes' => fn ($notes) => $notes->with('creator:id,name')->latest('id'),
                ]),
            )
            ->selectRaw('(select count(distinct se.student_id)
                from student_enrollments se
                where se.school_class_id = school_classes.id
                    and se.deleted_at is null) as students_count')
            ->when($request->search, function ($query, $search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            // Filter classes whose teacher assignment runs at the selected
            // class time (start_time | end_time stored on the assignment).
            ->when($request->class_time, function ($query, $classTime): void {
                [$start, $end] = explode('|', $classTime, 2);
                $query->whereExists(function ($q) use ($start, $end): void {
                    $q->select(DB::raw(1))
                        ->from('teacher_subject_assignments as tsa')
                        ->whereColumn('tsa.school_class_id', 'school_classes.id')
                        ->whereNull('tsa.deleted_at')
                        ->when($start, fn ($q2) => $q2->where('tsa.start_time', $start))
                        ->when($end, fn ($q2) => $q2->where('tsa.end_time', $end));
                });
            })
            // Sort by each class's earliest class time so rows arrive grouped
            // time-wise; classes without a class time are listed last.
            ->orderByRaw("{$earliestStart} is null")
            ->orderByRaw($earliestStart)
            ->orderByRaw("{$earliestEnd} is null")
            ->orderByRaw($earliestEnd)
            ->orderBy('level')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        // Load the student lists for the classes on this page so the Students
        // badge can open a detail modal. The roster is session-agnostic: a
        // student enrolled in the class in any academic session shows up.
        $pageClassIds = $classes->getCollection()->pluck('id');

        $studentsByClass = $pageClassIds->isNotEmpty()
            ? DB::table('student_enrollments as se')
                ->join('students as st', 'st.id', '=', 'se.student_id')
                ->join('users as u', 'u.id', '=', 'st.user_id')
                ->whereIn('se.school_class_id', $pageClassIds)
                ->whereNull('se.deleted_at')
                ->whereNull('st.deleted_at')
                ->groupBy('se.school_class_id', 'st.id', 'u.name', 'st.admission_number')
                ->orderBy('u.name')
                ->get([
                    'se.school_class_id',
                    'st.id as student_id',
                    'u.name as student_name',
                    'st.admission_number',
                ])
                ->groupBy('school_class_id')
            : collect();

        // Active students that can still be attached to a class from its
        // Students modal — only loaded for users allowed to manage the roster
        // ("students.update"); every class excludes its own current roster.
        // Shaped for the searchable picker (value/label/keywords): the label
        // shows the admission number and keywords allow matching on name or
        // admission number, which keeps long student lists usable.
        $activeStudents = $request->user()?->can('students.update')
            ? Student::query()
                ->join('users', 'users.id', '=', 'students.user_id')
                ->where('students.is_active', true)
                ->whereNull('students.deleted_at')
                ->whereNull('users.deleted_at')
                ->with('user:id,name')
                ->orderBy('users.name')
                ->get(['students.id', 'students.user_id', 'students.admission_number'])
                ->map(fn (Student $student) => [
                    'value' => $student->id,
                    'label' => ($student->user?->name ?? 'Unknown').' ('.$student->admission_number.')',
                    'keywords' => trim(($student->user?->name ?? '').' '.$student->admission_number),
                ])
            : collect();

        // Load the class times (from teacher assignments) for the classes on
        // this page so the table can show them instead of the numeric level.
        $timesByClass = $pageClassIds->isNotEmpty()
            ? TeacherSubjectAssignment::query()
                ->whereIn('school_class_id', $pageClassIds)
                ->orderByRaw('CASE WHEN start_time IS NULL THEN 1 ELSE 0 END')
                ->orderBy('start_time')
                ->orderBy('end_time')
                ->get(['school_class_id', 'start_time', 'end_time'])
                ->groupBy('school_class_id')
            : collect();

        // Distinct class-time options for the index filter dropdown.
        //
        // The options are derived from the same class scope the table uses:
        // non-deleted classes that match the current search. The class-time
        // filter itself is deliberately not applied here, otherwise the
        // dropdown would collapse to a single entry and the user could no
        // longer switch to another time slot. Soft-deleted classes and
        // assignments are excluded so an option never leads to an empty
        // result. The value keeps the "start|end" format the class_time
        // filter expects.
        $classTimeOptions = DB::table('teacher_subject_assignments as tsa')
            ->join('school_classes as sc', 'sc.id', '=', 'tsa.school_class_id')
            ->whereNull('tsa.deleted_at')
            ->whereNull('sc.deleted_at')
            ->when($request->search, function ($query, $search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('sc.name', 'like', "%{$search}%")
                        ->orWhere('sc.code', 'like', "%{$search}%");
                });
            })
            ->where(function ($q): void {
                $q->whereNotNull('tsa.start_time')->orWhereNotNull('tsa.end_time');
            })
            ->distinct()
            ->orderBy('tsa.start_time')
            ->orderBy('tsa.end_time')
            ->get(['tsa.start_time', 'tsa.end_time'])
            ->map(fn ($row) => [
                'value' => ($row->start_time ?? '') . '|' . ($row->end_time ?? ''),
                'label' => $row->start_time && $row->end_time
                    ? \Carbon\Carbon::parse($row->start_time)->format('g:i A')
                        . ' — ' . \Carbon\Carbon::parse($row->end_time)->format('g:i A')
                    : (($row->start_time ?? '—') . ' — ' . ($row->end_time ?? '—')),
            ])
            ->values()
            ->all();

        $classes->getCollection()->each(function (SchoolClass $class) use ($studentsByClass, $timesByClass, $activeStudents): void {
            $class->students_list = $studentsByClass->get($class->id, collect())->values();
            // Active students that are not enrolled in this class in any
            // session — the options of the modal's Add-student picker.
            $rosterIds = $class->students_list->pluck('student_id');
            $class->students_addable = $activeStudents
                ->reject(fn (array $option) => $rosterIds->contains($option['value']))
                ->values();
            $class->class_times = $timesByClass->get($class->id, collect())
                ->map(fn (TeacherSubjectAssignment $assignment) => [
                    'start_time' => $assignment->start_time?->format('H:i'),
                    'end_time' => $assignment->end_time?->format('H:i'),
                ])
                ->filter(fn (array $time) => $time['start_time'] !== null || $time['end_time'] !== null)
                ->unique()
                ->values();
            // The first (earliest) teacher-subject assignment of this class —
            // used to link to that class's attendance detail page
            // ("attendance.show", gated by AttendancePolicy::view).
            $class->attendance_assignment_id = $timesByClass->get($class->id, collect())
                ->first()
                ?->id;
        });

        // Overview tiles for the classes index. These are computed against the
        // whole table (not just the current page) so the tiles show true totals.
        $stats = [
            'total_classes' => (int) (function () use ($request): int {
                // Parents only see classes their children are enrolled in —
                // the same scope as the classes table — so the tile count
                // agrees with the listed rows instead of counting every
                // class in the school.
                $query = SchoolClass::query();

                if ($request->user() !== null
                    && $request->user()->hasRole(RoleEnum::Parent->value)) {
                    $parent = StudentParent::where('user_id', $request->user()->id)->first();
                    $studentIds = $parent?->students()
                        ->whereNull('students.deleted_at')
                        ->pluck('students.id');

                    if ($studentIds && $studentIds->isNotEmpty()) {
                        $query->whereExists(function ($q) use ($studentIds): void {
                            $q->select(DB::raw(1))
                                ->from('student_enrollments as se')
                                ->whereColumn('se.school_class_id', 'school_classes.id')
                                ->whereIn('se.student_id', $studentIds)
                                ->whereNull('se.deleted_at');
                        });
                    } else {
                        // Parent has no linked children: no classes to show.
                        return 0;
                    }
                }

                return $query->count();
            })(),
            // Matches the semantics of the table's "Students" column, which
            // counts the distinct students of each class. Summing that
            // per-class count means a student enrolled in several classes is
            // counted once per class — the same figure the column shows.
            'total_students' => (int) (function () use ($request): int {
                // Matches the semantics of the table's "Students" column, which
                // counts the distinct students of each class. Summing that
                // per-class count means a student enrolled in several classes is
                // counted once per class — the same figure the column shows.
                $sub = DB::table('student_enrollments as se')
                    ->join('school_classes as sc', 'sc.id', '=', 'se.school_class_id')
                    ->whereNull('se.deleted_at')
                    ->whereNull('sc.deleted_at')
                    ->groupBy('se.school_class_id')
                    ->selectRaw('count(distinct se.student_id) as students_count');

                // Teachers only see students enrolled in classes assigned to them.
                if ($request->user() !== null
                    && $request->user()->hasRole(RoleEnum::Teacher->value)) {
                    $teacherId = Teacher::where('user_id', $request->user()->id)->value('id');

                    if ($teacherId) {
                        $sub->whereExists(function ($q) use ($teacherId): void {
                            $q->select(DB::raw(1))
                                ->from('teacher_subject_assignments as tsa')
                                ->whereColumn('tsa.school_class_id', 'sc.id')
                                ->where('tsa.teacher_id', $teacherId)
                                ->whereNull('tsa.deleted_at');
                        });
                    }
                }

                return DB::query()->fromSub($sub, 'class_students')->sum('students_count');
            })(),
            // Matches the semantics of the table's "Papers" column, which
            // counts the papers of each class. Papers attached to a
            // soft-deleted class are excluded because that class no longer
            // appears in the table.
            'total_papers' => (int) (function () use ($request): int {
                // Matches the semantics of the table's "Papers" column, which
                // counts the papers of each class. Papers attached to a
                // soft-deleted class are excluded because that class no longer
                // appears in the table.
                $query = DB::table('class_papers as cp')
                    ->join('school_classes as sc', 'sc.id', '=', 'cp.school_class_id')
                    ->whereNull('cp.deleted_at')
                    ->whereNull('sc.deleted_at');

                // Teachers only see papers of classes assigned to them.
                if ($request->user() !== null
                    && $request->user()->hasRole(RoleEnum::Teacher->value)) {
                    $teacherId = Teacher::where('user_id', $request->user()->id)->value('id');

                    if ($teacherId) {
                        $query->whereExists(function ($q) use ($teacherId): void {
                            $q->select(DB::raw(1))
                                ->from('teacher_subject_assignments as tsa')
                                ->whereColumn('tsa.school_class_id', 'sc.id')
                                ->where('tsa.teacher_id', $teacherId)
                                ->whereNull('tsa.deleted_at');
                        });
                    }
                }

                return $query->count('cp.id');
            })(),
        ];

        return Inertia::render('Academic/Class/Index', [
            'classes' => $classes,
            'filters' => $request->only(['search', 'class_time']),
            'stats' => $stats,
            'classTimeOptions' => $classTimeOptions,
        ]);
    }

    public function show(Request $request, SchoolClass $schoolClass): Response
    {
        // Eager load relationships so the detail view gets all required data.
        $class = $schoolClass->load([
            'activeFromSession',
            'teacherSubjectAssignments.teacher.user',
            'notes.creator',
            'papers',
        ]);

        // Sort assignments by start time so teacher display and class times
        // are deterministic. Assignments without a start time are treated as
        // the latest option.
        $assignments = $class->teacherSubjectAssignments->sortBy(
            fn (TeacherSubjectAssignment $a) => $a->start_time ?? '99:59'
        );

        // Build teacher info from the earliest assignment (preferred) or the first one.
        $teacher = null;
        if ($assignments->isNotEmpty()) {
            $first = $assignments->first();
            $teacher = [
                'id' => $first->teacher->id ?? null,
                'name' => $first->teacher->user->name ?? 'Unknown',
                'employee_code' => $first->teacher->employee_code ?? '—',
                'qualification' => $first->teacher->qualification ?? '—',
                'bio' => $first->teacher->bio ?? '—',
                'photo_url' => $first->teacher->profileImageUrl(),
            ];
        }

        
        // Build the class times (deduplicated) from the assignments.
        // Values are formatted as "H:i" strings so they're JSON-safe
        // and can be consumed directly by the formatTime utility.
        $classTimes = $assignments->map(fn (TeacherSubjectAssignment $a) => [
            'start_time' => $a->start_time ? $a->start_time->format('H:i') : null,
            'end_time' => $a->end_time ? $a->end_time->format('H:i') : null,
        ])->unique(
            fn ($item) => $item['start_time'] . '|' . $item['end_time']
        )->values()->all();

        // Build the student roster from enrollments (same approach as index).
        $students = collect();
        if ($pageClassIds = collect([$schoolClass->id])) {
            $studentQuery = DB::table('student_enrollments as se')
                ->join('students as st', 'st.id', '=', 'se.student_id')
                ->join('users as u', 'u.id', '=', 'st.user_id')
                ->where('se.school_class_id', $schoolClass->id)
                ->whereNull('se.deleted_at')
                ->whereNull('st.deleted_at')
                ->orderBy('u.name');

            // Parents only see their own children enrolled in this class.
            if ($request->user() !== null && $request->user()->hasRole(RoleEnum::Parent->value)) {
                $parent = StudentParent::where('user_id', $request->user()->id)->first();
                $parentStudentIds = $parent?->students()
                    ->whereNull('students.deleted_at')
                    ->pluck('students.id');

                if ($parentStudentIds && $parentStudentIds->isNotEmpty()) {
                    $studentQuery->whereIn('se.student_id', $parentStudentIds);
                } else {
                    // Parent has no linked children: show no students.
                    $studentQuery->whereRaw('0 = 1');
                }
            }

            $students = $studentQuery->get([
                'se.school_class_id',
                'st.id as student_id',
                'u.name as student_name',
                'st.admission_number',
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->student_id,
                'name' => $row->student_name,
                'admission_number' => $row->admission_number ?? '—',
            ])
            ->values();
        }

        // Classwork attached to this class (list view).
        $classworks = $class->classworks()->with('creator:id,name')->latest('id')->get();

        // The active online class for the class (if any) — students use this to
        // join the live session via the "Take online class" permission.
        $onlineClass = $class->onlineClasses()
            ->active()
            ->whereNull('disabled_at')
            ->whereNotNull('meeting_link')
            ->latest('scheduled_at')
            ->first();

        return Inertia::render('Academic/Class/Detail', [
            'class' => $class,
            'classTimes' => $classTimes,
            'teacher' => $teacher,
            'students' => $students,
            'classworks' => $classworks,
            'onlineClass' => $onlineClass,
            'teacherSubjectAssignmentId' => $assignments->first()?->id,
        ]);
    }

    public function create(Request $request): Response
    {
        // The optional assignment section is only offered to users who may
        // create teacher assignments, so no teacher list is sent otherwise.
        $canAssign = $request->user()?->can('create', TeacherSubjectAssignment::class) ?? false;

        return Inertia::render('Academic/Class/Form', [
            'sessions' => AcademicSession::orderByDesc('start_date')->pluck('name', 'id'),
            'teachers' => $canAssign
                ? Teacher::query()
                    ->where('is_active', true)
                    ->with('user')
                    ->get()
                    ->map(fn (Teacher $teacher) => ['id' => $teacher->id, 'label' => $teacher->user->name])
                : [],
            'can_assign' => $canAssign,
        ]);
    }

    public function store(StoreRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $assignmentData = $data['assignment'] ?? [];
        unset($data['assignment']);

        // The class assignment section is optional: an assignment is only
        // created when a teacher is chosen and the user holds the
        // "teacher-assignments.create" permission (the section is hidden
        // server-side for users without it).
        $teacherId = $assignmentData['teacher_id'] ?? null;
        $canAssign = filled($teacherId)
            && ($request->user()?->can('create', TeacherSubjectAssignment::class) ?? false);

        $sessionId = null;
        if ($canAssign) {
            // Use the submitted session, falling back to the active one.
            $sessionId = ($assignmentData['academic_session_id'] ?? null)
                ?? AcademicSession::active()->value('id');

            // Resolve this before creating the class so a failure can never
            // leave a class behind without its assignment.
            if ($sessionId === null) {
                throw ValidationException::withMessages([
                    'assignment.academic_session_id' => 'Select an academic session for the class assignment.',
                ]);
            }
        }

        // The form no longer collects a sort order, so new classes are
        // appended to the end of the existing ordering.
        $data['level'] = (int) SchoolClass::withTrashed()->max('level') + 1;

        return DB::transaction(function () use ($data, $assignmentData, $teacherId, $sessionId, $canAssign): RedirectResponse {
            $schoolClass = SchoolClass::create($data);

            if ($canAssign) {
                $assignment = TeacherSubjectAssignment::create([
                    'teacher_id' => $teacherId,
                    'academic_session_id' => $sessionId,
                    'school_class_id' => $schoolClass->id,
                    'start_time' => $assignmentData['start_time'] ?? null,
                    'end_time' => $assignmentData['end_time'] ?? null,
                    'days_of_week' => $assignmentData['days_of_week'] ?? [],
                ]);

                ActivityLogService::created('Teacher Assignments', $assignment, 'Created class assignment');
            }

            return redirect()->route('classes.index')
                ->with('success', 'Class created successfully.');
        });
    }

    public function edit(Request $request, SchoolClass $schoolClass): Response
    {
        // The optional assignment section is only offered to users who may
        // manage teacher assignments, so no teacher list is sent otherwise.
        // The permission is checked directly (the policy's update() method
        // needs a model instance, which does not exist on a form page).
        $canAssign = $request->user()?->can('teacher-assignments.update') ?? false;

        // The class's existing assignments, so the edit form can show what is
        // already assigned and let a teacher pick one to update.
        $assignments = $schoolClass->teacherSubjectAssignments()
            ->with('teacher.user', 'academicSession')
            ->orderByRaw('CASE WHEN start_time IS NULL THEN 1 ELSE 0 END')
            ->orderBy('start_time')
            ->get();

        $assignmentPayload = $assignments
            ->map(fn (TeacherSubjectAssignment $assignment) => [
                'id' => $assignment->id,
                'teacher_id' => $assignment->teacher_id,
                'teacher_name' => $assignment->teacher?->user?->name ?? '—',
                'academic_session_id' => $assignment->academic_session_id,
                'session_name' => $assignment->academicSession?->name ?? '—',
                'start_time' => $assignment->start_time?->format('H:i') ?? null,
                'end_time' => $assignment->end_time?->format('H:i') ?? null,
                'days_of_week' => $assignment->days_of_week ?? [],
            ])
            ->values();

        // Teachers already assigned to this class stay in the list even when
        // they are no longer active, so the form shows the current teacher
        // instead of silently dropping them from the assignment.
        $assignedTeacherIds = $assignments->pluck('teacher_id')->unique()->filter();

        $teachers = $canAssign
            ? Teacher::query()
                ->where('is_active', true)
                ->orWhereIn('id', $assignedTeacherIds)
                ->with('user')
                ->get()
                ->sortBy(fn (Teacher $teacher) => $teacher->user?->name ?? '')
                ->values()
                ->map(fn (Teacher $teacher) => ['id' => $teacher->id, 'label' => $teacher->user->name])
                ->values()
            : [];

        return Inertia::render('Academic/Class/Form', [
            'class' => $schoolClass,
            'sessions' => AcademicSession::orderByDesc('start_date')->pluck('name', 'id'),
            'teachers' => $teachers,
            'can_assign' => $canAssign,
            'assignments' => $assignmentPayload,
        ]);
    }

    public function update(UpdateRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $data = $request->validated();
        $assignmentData = $data['assignment'] ?? [];
        unset($data['assignment']);

        DB::transaction(function () use ($request, $schoolClass, $data, $assignmentData): void {
            $schoolClass->update($data);

            // The class assignment section is optional: an assignment is only
            // touched when a teacher is chosen and the user holds the
            // "teacher-assignments" permissions (the section is hidden
            // server-side for users without them).
            $teacherId = $assignmentData['teacher_id'] ?? null;
            $user = $request->user();
            $canAssign = filled($teacherId)
                && (($user?->can('teacher-assignments.update') ?? false)
                    || ($user?->can('teacher-assignments.create') ?? false));

            if (! $canAssign) {
                return;
            }

            // The assignment the form is editing. The form sends the id of the
            // assignment it pre-filled, so the very same row is updated instead
            // of a new one being created next to it. The id is scoped to this
            // class, so a crafted payload can never touch another class's row.
            $assignmentId = $assignmentData['id'] ?? null;

            $assignment = null;

            if ($assignmentId !== null) {
                $assignment = $schoolClass->teacherSubjectAssignments()
                    ->whereKey($assignmentId)
                    ->first();
            }

            // The session the assignment belongs to. It is resolved on the
            // server only: the session is no longer picked in the browser, so
            // an existing assignment keeps the session it already belongs to
            // and a brand new one falls back to the active session. Editing a
            // class can therefore never move an assignment to another
            // session, not even through a crafted payload.
            $sessionId = $assignment !== null
                ? $assignment->academic_session_id
                : AcademicSession::active()->value('id');

            if ($sessionId === null) {
                throw ValidationException::withMessages([
                    'assignment.academic_session_id' => 'Select an academic session for the class assignment.',
                ]);
            }

            // Without an id (or with an id that no longer exists) fall back to
            // the class/teacher combination, so editing a class does not pile
            // up duplicate assignments for the same teacher. The active
            // session is preferred, but an assignment that already exists for
            // this teacher in an earlier session is reused rather than
            // duplicated.
            if ($assignment === null) {
                $assignment = $schoolClass->teacherSubjectAssignments()
                    ->where('teacher_id', $teacherId)
                    ->orderByRaw('CASE WHEN academic_session_id = ? THEN 0 ELSE 1 END', [$sessionId])
                    ->orderByDesc('academic_session_id')
                    ->first();

                if ($assignment !== null) {
                    $sessionId = $assignment->academic_session_id;
                }
            }

            $attributes = [
                'teacher_id' => $teacherId,
                'academic_session_id' => $sessionId,
                'school_class_id' => $schoolClass->id,
                'start_time' => $assignmentData['start_time'] ?? null,
                'end_time' => $assignmentData['end_time'] ?? null,
                'days_of_week' => $assignmentData['days_of_week'] ?? [],
            ];

            if ($assignment) {
                $assignment->update($attributes);

                ActivityLogService::updated('Teacher Assignments', $assignment, 'Updated class assignment');
            } else {
                $assignment = TeacherSubjectAssignment::create($attributes);

                ActivityLogService::created('Teacher Assignments', $assignment, 'Created class assignment');
            }
        });

        return redirect()->route('classes.index')
            ->with('success', 'Class updated successfully.');
    }

    public function destroy(SchoolClass $schoolClass): RedirectResponse
    {
        DB::transaction(function () use ($schoolClass): void {
            // The class's teacher assignments drive the weekly timetable and
            // the teacher-assignments list, so they are soft-deleted together
            // with the class (same pattern as deleting an invoice removes its
            // payments) instead of being left behind as orphaned entries.
            $schoolClass->teacherSubjectAssignments()->delete();

            $schoolClass->delete();
        });

        return redirect()->route('classes.index')
            ->with('success', 'Class deleted successfully.');
    }

    /**
     * Store a note against a class (authorized via StoreNoteRequest —
     * "classes.create-notes"). Super Admin holds it via Gate::before; the
     * super admin can grant it to any role from /roles. Parents holding
     * "classes.view-notes" read the notes from the Class Notes page.
     */
    public function storeNote(StoreNoteRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $schoolClass->notes()->create($request->validated());

        return back()->with('success', 'Note added successfully.');
    }

    /**
     * Delete a note attached to a class (authorized via DestroyNoteRequest —
     * "classes.create-notes").
     */
    public function destroyNote(DestroyNoteRequest $request, SchoolClass $schoolClass, ClassNote $classNote): RedirectResponse
    {
        if ($classNote->school_class_id !== $schoolClass->id) {
            abort(403);
        }

        $classNote->delete();

        return back()->with('success', 'Note deleted successfully.');
    }

    /**
     * Attach a student to the class roster (authorized via
     * SchoolClassPolicy::manageStudents — "students.update").
     *
     * The roster is session-agnostic: an enrollment in any academic session
     * counts as attached. The unique (student, session, class) key includes
     * soft-deleted rows, so a previously detached enrollment is restored
     * instead of recreated (same approach as StudentService::syncClassSelection).
     */
    public function attachStudent(AttachStudentRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorize('manageStudents', $schoolClass);

        $studentId = $request->validated('student_id');

        // Enrolled somewhere already (any session) — harmless no-op.
        $alreadyAttached = StudentEnrollment::where('student_id', $studentId)
            ->where('school_class_id', $schoolClass->id)
            ->exists();

        if (! $alreadyAttached) {
            $enrollment = StudentEnrollment::withTrashed()
                ->where('student_id', $studentId)
                ->where('school_class_id', $schoolClass->id)
                ->orderByDesc('id')
                ->first();

            if ($enrollment) {
                $enrollment->restore();
            } else {
                // A brand-new enrollment still needs a session for its
                // foreign key: prefer the active one, else the latest.
                $session = AcademicSession::active()->first()
                    ?? AcademicSession::query()->orderByDesc('start_date')->orderByDesc('id')->first();

                if (! $session) {
                    return back()->withErrors(['student_id' => 'No academic session exists yet.']);
                }

                StudentEnrollment::create([
                    'student_id' => $studentId,
                    'academic_session_id' => $session->id,
                    'school_class_id' => $schoolClass->id,
                ]);
            }
        }

        return back()->with('success', 'Student added to the class.');
    }

    /**
     * Detach a student from the class roster. Every enrollment row for this
     * class (any session) is soft-deleted so the student leaves the roster
     * completely; history is preserved and a repeat call is a harmless
     * no-op (idempotent).
     */
    public function detachStudent(SchoolClass $schoolClass, Student $student): RedirectResponse
    {
        $this->authorize('manageStudents', $schoolClass);

        StudentEnrollment::where('student_id', $student->id)
            ->where('school_class_id', $schoolClass->id)
            ->delete();

        return back()->with('success', 'Student removed from the class.');
    }

    /**
     * Upload one or more papers (PDF/Word) against a class.
     *
     * Authorization happens in UploadPapersRequest (classes.upload-papers);
     * the files are kept on the private "local" disk so they can only be
     * served through the permission-gated download route.
     */
    public function uploadPapers(UploadPapersRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $validated = $request->validated();
        $dateOfUpload = $validated['date_of_upload'] ?? now()->toDateString();

        foreach ($request->file('papers') as $file) {
            $schoolClass->papers()->create([
                'file_path' => $file->store('class-papers', 'local'),
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'date_of_upload' => $dateOfUpload,
            ]);
        }

        return back()->with('success', 'Papers uploaded successfully.');
    }

    /**
     * Download a paper that was uploaded for a class ("classes.download-papers").
     */
    public function downloadPaper(ClassPaper $paper): StreamedResponse
    {
        $class = $paper->schoolClass()->withTrashed()->firstOrFail();

        $this->authorize('downloadPapers', $class);

        abort_unless(Storage::disk('local')->exists($paper->file_path), 404);

        // Images are displayed inline in the browser; documents are downloaded.
        if (str_starts_with($paper->mime_type, 'image/')) {
            return Storage::disk('local')->response($paper->file_path, $paper->original_name);
        }

        return Storage::disk('local')->download($paper->file_path, $paper->original_name);
    }

    /**
     * Remove a paper from a class ("classes.delete-papers").
     */
    public function destroyPaper(ClassPaper $paper): RedirectResponse
    {
        $class = $paper->schoolClass()->withTrashed()->firstOrFail();

        $this->authorize('deletePapers', $class);

        Storage::disk('local')->delete($paper->file_path);
        $paper->delete();

        return back()->with('success', 'Paper deleted successfully.');
    }

    /**
     * Download a PDF of all classes ("classes.download-all").
     * Super Admin bypasses this check via Gate::before.
     */
    public function downloadAllPdf(Request $request, SchoolSettingsService $settingsService): \Illuminate\Http\Response
    {
        $this->authorize('classes.download-all');

        $school = $settingsService->get();

        $logoBase64 = null;
        $media = $school->getFirstMedia($school::LOGO_COLLECTION);
        if ($media && file_exists($media->getPath())) {
            $logoBase64 = 'data:' . $media->mime_type . ';base64,' . base64_encode(file_get_contents($media->getPath()));
        }

        $rows = $this->getAllClassesData();

        $pdf = Pdf::loadView('pdf.classes-all', [
            'school' => $school,
            'logoBase64' => $logoBase64,
            'classes' => $rows,
            'totalClasses' => $rows->count(),
            'totalStudents' => $rows->sum('students_count'),
            'generatedAt' => now()->format('d M Y, h:i A'),
        ]);

        return $pdf->download('all-classes.pdf');
    }

    /**
     * Download a CSV of all classes (\"classes.download-all\").
     * Uses only native PHP fputcsv — no third-party library required.
     * Super Admin bypasses this check via Gate::before.
     */
    public function downloadAllCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorize('classes.download-all');

        $rows = $this->getAllClassesData();

        $callback = function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['#', 'Class Name', 'Session', 'Class Time', 'Students']);

            foreach ($rows as $index => $row) {
                fputcsv($handle, [
                    $index + 1,
                    $row['name'],
                    $row['session'],
                    $row['class_time'],
                    $row['students'],
                ]);
            }

            fclose($handle);
        };

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="all-classes.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        return new StreamedResponse($callback, 200, $headers);
    }

    /**
     * Fetch all classes data (name, session, class time, students) shared by
     * the PDF and CSV downloads. Ordered by level then name.
     *
     * @return \Illuminate\Support\Collection<int, array>
     */
    private function getAllClassesData(): \Illuminate\Support\Collection
    {
        // All active classes ordered by level then name.
        $classes = SchoolClass::query()
            ->with(['activeFromSession:id,name'])
            ->whereNull('school_classes.deleted_at')
            ->orderBy('level')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'level', 'active_from_session_id', 'is_active']);

        // Class times (start_time | end_time) from teacher assignments, per class.
        $timesByClass = TeacherSubjectAssignment::query()
            ->whereIn('school_class_id', $classes->pluck('id'))
            ->whereNull('deleted_at')
            ->whereNotNull('start_time')
            ->get(['school_class_id', 'start_time', 'end_time'])
            ->groupBy('school_class_id');

        // Students enrolled in each class (session-agnostic roster).
        $studentsByClass = DB::table('student_enrollments as se')
            ->join('students as st', 'st.id', '=', 'se.student_id')
            ->join('users as u', 'u.id', '=', 'st.user_id')
            ->whereIn('se.school_class_id', $classes->pluck('id'))
            ->whereNull('se.deleted_at')
            ->whereNull('st.deleted_at')
            ->whereNull('u.deleted_at')
            ->orderBy('u.name')
            ->get([
                'se.school_class_id',
                'u.name as student_name',
            ])
            ->groupBy('school_class_id');

        // 12-hour time formatter for the CLASS TIME column. Handles both
        // full datetimes ("2026-12-21 17:30:00") and time-only values ("17:30:00").
        $formatTime12 = function (?string $time): string {
            if (!$time) {
                return '—';
            }
            $dt = \DateTime::createFromFormat('Y-m-d H:i:s', $time)
                ?? \DateTime::createFromFormat('Y-m-d H:i', $time)
                ?? \DateTime::createFromFormat('H:i:s', $time)
                ?? \DateTime::createFromFormat('H:i', $time);
            return $dt ? $dt->format('g:i A') : $time;
        };

        $rows = collect();
        foreach ($classes as $class) {
            $times = $timesByClass->get($class->id, collect());
            $classTime = $times->isNotEmpty()
                ? $times->map(fn ($t) => $formatTime12($t->start_time) . ' – ' . $formatTime12($t->end_time))->implode(', ')
                : '—';

            $students = $studentsByClass->get($class->id, collect());

            $rows->push([
                'id' => $class->id,
                'name' => $class->name,
                'session' => $class->activeFromSession?->name ?? '—',
                'class_time' => $classTime,
                'students' => $students->map(fn ($s) => $s->student_name)->implode(', '),
                'students_count' => $students->count(),
                'is_active' => (bool) $class->is_active,
            ]);
        }

        return $rows;
    }
}
