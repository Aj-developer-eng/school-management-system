<?php

namespace App\Policies;

use App\Models\SchoolClass;
use App\Models\User;

class SchoolClassPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('classes.view');
    }

    public function view(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.view');
    }

    public function create(User $user): bool
    {
        return $user->can('classes.create');
    }

    public function update(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.update');
    }

    public function delete(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.delete');
    }

    /**
     * Upload PDF/Word papers against a class (gated by "classes.upload-papers",
     * which a super admin can grant to any role from /roles).
     */
    public function uploadPapers(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.upload-papers');
    }

    /**
     * Download papers uploaded for a class ("classes.download-papers").
     */
    public function downloadPapers(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.download-papers');
    }

    /**
     * Remove a paper from a class ("classes.delete-papers").
     */
    public function deletePapers(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.delete-papers');
    }

    /**
     * Add a note to a class (gated by "classes.create-notes", which a super
     * admin can grant to any role from /roles).
     */
    public function createNotes(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.create-notes');
    }

    /**
     * View the notes attached to a class ("classes.view-notes"). Parents hold
     * this permission and are scoped to their children's classes.
     */
    public function viewNotes(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.view-notes');
    }

    /** Download a PDF of all classes (gated by "classes.download-all"). */
    public function downloadAll(User $user): bool
    {
        return $user->can('classes.download-all');
    }

    /**
     * Attach students to / detach students from the class roster
     * (gated by "students.update", which a super admin can grant from /roles).
     */
    public function manageStudents(User $user, SchoolClass $class): bool
    {
        return $user->can('students.update');
    }
}
