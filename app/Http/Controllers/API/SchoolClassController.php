<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\SchoolClass\StoreRequest;
use App\Http\Requests\SchoolClass\UpdateRequest;
use App\Http\Resources\SchoolClassResource;
use App\Models\SchoolClass;
use App\Models\StudentParent;
use App\Models\Teacher;
use App\Enums\RoleEnum;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SchoolClassController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(SchoolClass::class, 'school_class');
    }

    /**
     * List the school classes.
     *
     * Teachers only see classes they are assigned to teach; parents only see
     * the classes their children are enrolled in. All other authenticated
     * roles see every class.
     */
    public function index(Request $request)
    {
        $query = SchoolClass::query()
            ->with(['activeFromSession'])
            ->withCount('teacherSubjectAssignments')
            ->whereNull('school_classes.deleted_at');

        // Teachers only see classes assigned to them.
        if ($request->user()->hasRole(RoleEnum::Teacher->value)) {
            $teacherId = Teacher::where('user_id', $request->user()->id)->value('id');

            if ($teacherId) {
                $query->whereHas('teacherSubjectAssignments', function ($q) use ($teacherId): void {
                    $q->where('teacher_id', $teacherId)
                        ->whereNull('deleted_at');
                });
            } else {
                $query->whereRaw('0 = 1');
            }
        }

        // Parents only see classes their children are enrolled in.
        if ($request->user()->hasRole(RoleEnum::Parent->value)) {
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
                $query->whereRaw('0 = 1');
            }
        }

        return SchoolClassResource::collection(
            $query->orderBy('level')
                ->orderBy('name')
                ->paginate($request->integer('per_page', 15))
                ->withQueryString()
        );
    }

    /**
     * Get a single school class.
     */
    public function show(SchoolClass $school_class)
    {
        return new SchoolClassResource($school_class->load(['activeFromSession']));
    }

    /**
     * Create a new school class.
     *
     * Note: teacher-subject assignments are intentionally handled separately
     * (via the teacher-assignments API); this endpoint only persists the
     * class record itself.
     */
    public function store(StoreRequest $request)
    {
        $schoolClass = SchoolClass::create($request->only([
            'name',
            'code',
            'level',
            'description',
            'active_from_session_id',
            'is_active',
        ]));

        return (new SchoolClassResource(
            $schoolClass->load('activeFromSession')
        ))->response()->setStatusCode(201);
    }

    /**
     * Update an existing school class.
     */
    public function update(UpdateRequest $request, SchoolClass $school_class)
    {
        $school_class->update($request->only([
            'name',
            'code',
            'level',
            'description',
            'active_from_session_id',
            'is_active',
        ]));

        return new SchoolClassResource($school_class->load('activeFromSession'));
    }

    /**
     * Delete (soft-delete) a school class.
     */
    public function destroy(SchoolClass $school_class)
    {
        $school_class->delete();

        return response()->json([
            'message' => 'Class deleted successfully.',
        ]);
    }
}
