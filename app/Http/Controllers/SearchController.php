<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SearchController extends Controller
{
    /**
     * Search across the whole database (users, teachers, students).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function __invoke(Request $request)
    {
        $request->validate([
            'q' => 'required|string|min:2',
        ]);

        $q = $request->input('q');
        $like = "%{$q}%";

        $results = [];

        // Users (staff / admins / parents)
        $users = User::with('roles:id,name')
            ->where(function ($query) use ($like): void {
                $query->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            })
            ->orderBy('name')
            ->limit(5)
            ->get();

        foreach ($users as $user) {
            $role = $user->roles->first()?->name ?? 'User';
            $results[] = [
                'type' => 'user',
                'title' => $user->name,
                'subtitle' => $user->email.' • '.Str::title($role),
                'url' => route('users.edit', $user),
                'icon' => 'User',
            ];
        }

        // Teachers (search via linked user + employee code)
        $teachers = Teacher::with('user:id,name,email')
            ->join('users', 'users.id', '=', 'teachers.user_id')
            ->where(function ($query) use ($like): void {
                $query->where('users.name', 'like', $like)
                    ->orWhere('users.email', 'like', $like)
                    ->orWhere('teachers.employee_code', 'like', $like);
            })
            ->select('teachers.*')
            ->orderBy('users.name')
            ->limit(5)
            ->get();

        foreach ($teachers as $teacher) {
            $user = $teacher->user;
            $results[] = [
                'type' => 'teacher',
                'title' => $user?->name ?? 'Teacher',
                'subtitle' => ($user?->email ?? '').' • '.($teacher->employee_code ? 'Code '.$teacher->employee_code : 'Teacher'),
                'url' => route('teachers.edit', $teacher),
                'icon' => 'Library',
            ];
        }

        // Students (search via linked user + admission number)
        $students = Student::with('user:id,name,email')
            ->join('users', 'users.id', '=', 'students.user_id')
            ->where(function ($query) use ($like): void {
                $query->where('users.name', 'like', $like)
                    ->orWhere('users.email', 'like', $like)
                    ->orWhere('students.admission_number', 'like', $like);
            })
            ->select('students.*')
            ->orderBy('users.name')
            ->limit(5)
            ->get();

        foreach ($students as $student) {
            $user = $student->user;
            $results[] = [
                'type' => 'student',
                'title' => $user?->name ?? 'Student',
                'subtitle' => ($user?->email ?? '').' • '.$student->admission_number,
                'url' => route('students.edit', $student),
                'icon' => 'GraduationCap',
            ];
        }

        // De-duplicate by URL and cap the total result set.
        $seen = [];
        $unique = [];
        foreach ($results as $result) {
            if (isset($seen[$result['url']])) {
                continue;
            }
            $seen[$result['url']] = true;
            $unique[] = $result;
        }

        return response()->json(array_slice($unique, 0, 8));
    }
}
