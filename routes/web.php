<?php

use App\Http\Controllers\AcademicSessionController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ClassNoteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FeeConcessionController;
use App\Http\Controllers\FeeInvoiceController;
use App\Http\Controllers\FeePaymentController;
use App\Http\Controllers\FeeReportController;
use App\Http\Controllers\FeeStructureController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnlineClassController;
use App\Http\Controllers\ParentChatController;
use App\Http\Controllers\ParentMessagesController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegisterStudentController;
use App\Http\Controllers\RegistrationRequestController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SchoolClassController;
use App\Http\Controllers\SchoolSettingController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SpecialRequestController;
use App\Http\Controllers\StaffMessagesController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentParentController;
use App\Http\Controllers\TeacherAssignmentController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TeacherReportController;
use App\Http\Controllers\TestController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingPageController::class)->name('landing');
Route::get('/register-student', [RegisterStudentController::class, 'create'])->name('register_student');
Route::post('/register-student', [RegisterStudentController::class, 'store'])->name('register_student.store');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::patch('/dashboard/assignments/{assignment}/start', [DashboardController::class, 'startAssignment'])
        ->name('dashboard.assignments.start');
    Route::patch('/dashboard/assignments/{assignment}/complete', [DashboardController::class, 'completeAssignment'])
        ->name('dashboard.assignments.complete');
    Route::patch('/dashboard/assignments/{assignment}/reset', [DashboardController::class, 'resetAssignment'])
        ->name('dashboard.assignments.reset');

    Route::get('/backups/download', [BackupController::class, 'download'])
        ->name('backups.download');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::patch('academic-sessions/bulk-activation', [AcademicSessionController::class, 'bulkActivation'])
        ->name('academic-sessions.bulk-activation');

    // Registered after the bulk-activation route above so "bulk-activation"
    // is never captured as an {academicSession} id.
    Route::resource('academic-sessions', AcademicSessionController::class)
        ->except(['show'])
        ->names('academic-sessions');

    Route::resource('classes', SchoolClassController::class)
        ->except(['show'])
        ->parameters(['classes' => 'school_class'])
        ->names('classes');


    // Download a PDF of all classes — gated by "classes.download-all".
    Route::get('classes/pdf', [SchoolClassController::class, 'downloadAllPdf'])
        ->name('classes.pdf')
        ->middleware('can:classes.download-all');

    // Download a CSV of all classes — gated by "classes.download-all".
    Route::get('classes/csv', [SchoolClassController::class, 'downloadAllCsv'])
        ->name('classes.csv')
        ->middleware('can:classes.download-all');

    Route::get('classes/{school_class}', [SchoolClassController::class, 'show'])
        ->name('classes.show');

    // Class papers (PDF/Word exam papers) — permission gated via the
    // classes.upload-papers / classes.download-papers / classes.delete-papers
    // permissions (see SchoolClassPolicy).
    Route::post('classes/{school_class}/papers', [SchoolClassController::class, 'uploadPapers'])
        ->name('classes.papers.store');
    Route::get('classes/papers/{paper}/download', [SchoolClassController::class, 'downloadPaper'])
        ->name('classes.papers.download');
    Route::delete('classes/papers/{paper}', [SchoolClassController::class, 'destroyPaper'])
        ->name('classes.papers.destroy');

    // Class notes — permission gated via the classes.create-notes /
    // classes.view-notes permissions (see SchoolClassPolicy). Parents hold
    // view-notes and are scoped to their children's classes on the index.
    Route::post('classes/{school_class}/notes', [SchoolClassController::class, 'storeNote'])
        ->name('classes.notes.store');
    Route::delete('classes/{school_class}/notes/{class_note}', [SchoolClassController::class, 'destroyNote'])
        ->name('classes.notes.destroy');
    Route::get('class-notes', [ClassNoteController::class, 'index'])
        ->name('class-notes.index')
        ->middleware('can:classes.view-notes');

    // Class roster (student enrollments) — permission gated via the
    // students.update permission (SchoolClassPolicy::manageStudents):
    // add or remove students against a class from the Students modal.
    Route::post('classes/{school_class}/students', [SchoolClassController::class, 'attachStudent'])
        ->name('classes.students.attach');
    Route::delete('classes/{school_class}/students/{student}', [SchoolClassController::class, 'detachStudent'])
        ->name('classes.students.detach');

    // Parent-teacher chat — gated by the "teacher-parent.chat" permission.
    Route::get('classes/{school_class}/students/{student}/chat',
        [ParentChatController::class, 'index'])
        ->name('classes.students.chat');
    Route::post('classes/{school_class}/students/{student}/chat',
        [ParentChatController::class, 'store'])
        ->name('classes.students.chat.store');

    // Parent-facing messages — conversation list and per-teacher chat.
    Route::get('parent/messages', [ParentMessagesController::class, 'index'])
        ->name('parent.messages');
    Route::get('parent/messages/{teacher}', [ParentMessagesController::class, 'show'])
        ->name('parent.messages.teacher');
    Route::post('parent/messages/{teacher}', [ParentMessagesController::class, 'store'])
        ->name('parent.messages.teacher.store');

    Route::get('registration-requests', [RegistrationRequestController::class, 'index'])->name('registration-requests.index')->middleware('can:registration-requests.view');
    Route::patch('registration-requests/{registrationRequest}/approve', [RegistrationRequestController::class, 'approve'])->name('registration-requests.approve')->middleware('can:registration-requests.approve');
    Route::patch('registration-requests/{registrationRequest}/reject', [RegistrationRequestController::class, 'reject'])->name('registration-requests.reject')->middleware('can:registration-requests.reject');
    Route::patch('registration-requests/{registrationRequest}/assign', [RegistrationRequestController::class, 'assign'])->name('registration-requests.assign')->middleware('can:registration-requests.update');

    Route::resource('teachers', TeacherController::class)
        ->except(['show'])
        ->names('teachers');

    Route::resource('teacher-assignments', TeacherAssignmentController::class)
        ->except(['show'])
        ->parameters(['teacher-assignments' => 'teacher_assignment'])
        ->names('teacher-assignments');

    Route::resource('students', StudentController::class)
        ->names('students');

    Route::patch('students/{student}/toggle-active', [StudentController::class, 'toggleActive'])
        ->name('students.toggle-active');
    Route::get('students/{student}/pdf', [StudentController::class, 'downloadPdf'])
        ->name('students.pdf');

    Route::resource('parents', StudentParentController::class)
        ->except(['show'])
        ->names('parents');

    Route::resource('users', UserController::class)
        ->except(['show'])
        ->names('users');

    Route::get('search', SearchController::class)->name('search');

    Route::get('hrm', [UserController::class, 'hrm'])
        ->name('hrm.index');
    Route::post('hrm/{user}/payroll', [UserController::class, 'updatePayroll'])
        ->name('hrm.payroll.update');
    Route::post('hrm/pay-all', [UserController::class, 'payAll'])
        ->name('hrm.payall');
    Route::get('hrm/payroll-export', [UserController::class, 'exportPayroll'])
        ->name('hrm.payroll.export');

    Route::resource('expenses', ExpenseController::class)
        ->except(['show'])
        ->names('expenses');

    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('roles', [RoleController::class, 'storeRole'])->name('roles.store');
    Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroyRole'])->name('roles.destroy');
    Route::post('permissions', [RoleController::class, 'storePermission'])->name('permissions.store');

    Route::get('school-settings', [SchoolSettingController::class, 'edit'])
        ->name('school-settings.edit');
    Route::post('school-settings', [SchoolSettingController::class, 'update'])
        ->name('school-settings.update');

    Route::get('landing-page', [LandingPageController::class, 'edit'])
        ->name('landing-page.edit');
    Route::post('landing-page', [LandingPageController::class, 'update'])
        ->name('landing-page.update');

    Route::get('fee-reports', [FeeReportController::class, 'index'])
        ->name('fee-reports.index')
        ->middleware('can:fee-invoices.view');
    Route::get('fee-reports/trashed', [FeeReportController::class, 'trashed'])
        ->name('fee-reports.trashed');
    Route::get('fee-reports/trashed/{id}/pdf', [FeeReportController::class, 'trashedPdf'])
        ->name('fee-reports.trashed.pdf');

    Route::get('teacher-reports', [TeacherReportController::class, 'index'])
        ->name('teacher-reports.index')
        ->middleware('can:teacher-assignments.view');

    Route::resource('fee-structures', FeeStructureController::class)
        ->except(['show'])
        ->parameters(['fee-structures' => 'fee_structure'])
        ->names('fee-structures');

    Route::post('fee-invoices/bulk-generate', [FeeInvoiceController::class, 'bulkGenerate'])
        ->name('fee-invoices.bulk-generate');
    Route::patch('fee-invoices/{fee_invoice}/cancel', [FeeInvoiceController::class, 'cancel'])
        ->name('fee-invoices.cancel');
    Route::get('fee-invoices/{fee_invoice}/pdf', [FeeInvoiceController::class, 'downloadPdf'])
        ->name('fee-invoices.pdf');
    Route::get('fee-invoices/{fee_invoice}/print', [FeeInvoiceController::class, 'printInvoice'])
        ->name('fee-invoices.print');
    Route::get('fee-invoices/csv', [FeeInvoiceController::class, 'downloadAllCsv'])
        ->name('fee-invoices.csv')
        ->middleware('can:fee-invoices.view');
    Route::resource('fee-invoices', FeeInvoiceController::class)
        ->parameters(['fee-invoices' => 'fee_invoice'])
        ->names('fee-invoices');

    Route::get('fee-payments/create', [FeePaymentController::class, 'create'])
        ->name('fee-payments.create');
    Route::post('fee-payments', [FeePaymentController::class, 'store'])
        ->name('fee-payments.store');
    Route::delete('fee-payments/{fee_payment}', [FeePaymentController::class, 'destroy'])
        ->name('fee-payments.destroy');

    Route::resource('fee-concessions', FeeConcessionController::class)
        ->except(['show'])
        ->parameters(['fee-concessions' => 'fee_concession'])
        ->names('fee-concessions');

    Route::get('attendance', [AttendanceController::class, 'index'])
        ->name('attendance.index')
        ->middleware('can:attendances.view');
    Route::get('attendance/report', [AttendanceController::class, 'report'])
        ->name('attendance.report');
    Route::get('attendance/report/export', [AttendanceController::class, 'export'])
        ->name('attendance.report.export')
        ->middleware('can:attendances.view');
    Route::get('attendance/student/{student}', [AttendanceController::class, 'studentDetail'])
        ->name('attendance.student');
    Route::get('attendance/{assignment}', [AttendanceController::class, 'show'])
        ->name('attendance.show')
        ->middleware('can:attendances.view');
    Route::post('attendance/{assignment}', [AttendanceController::class, 'store'])
        ->name('attendance.store')
        ->middleware('can:attendances.create');

    Route::get('special-requests', [SpecialRequestController::class, 'index'])
        ->name('special-requests.index');
    Route::get('special-requests/create', [SpecialRequestController::class, 'create'])
        ->name('special-requests.create');
    Route::post('special-requests', [SpecialRequestController::class, 'store'])
        ->name('special-requests.store');
    Route::get('special-requests/{special_request}', [SpecialRequestController::class, 'show'])
        ->name('special-requests.show');
    Route::get('special-requests/{special_request}/edit', [SpecialRequestController::class, 'edit'])
        ->name('special-requests.edit');
    Route::put('special-requests/{special_request}', [SpecialRequestController::class, 'update'])
        ->name('special-requests.update');
    Route::patch('special-requests/{special_request}/respond', [SpecialRequestController::class, 'respond'])
        ->name('special-requests.respond');

    Route::patch('tests/{test}/conducted', [TestController::class, 'markConducted'])
        ->name('tests.conducted');
    Route::post('tests/{test}/results', [TestController::class, 'saveResults'])
        ->name('tests.results.store');
    Route::patch('tests/{test}/publish', [TestController::class, 'publishResults'])
        ->name('tests.publish');
    Route::resource('tests', TestController::class)
        ->names('tests');

    Route::get('activity-logs', [ActivityLogController::class, 'index'])
        ->name('activity-logs.index');

    Route::patch('online-classes/{online_class}/toggle', [OnlineClassController::class, 'toggleStatus'])
        ->name('online-classes.toggle');
    Route::get('online-classes/{online_class}/attendance', [OnlineClassController::class, 'attendance'])
        ->name('online-classes.attendance');
    Route::post('online-classes/{online_class}/attendance', [OnlineClassController::class, 'storeAttendance'])
        ->name('online-classes.attendance.store');
    Route::resource('online-classes', OnlineClassController::class)
        ->except(['show'])
        ->parameters(['online-classes' => 'online_class'])
        ->names('online-classes');

    // Classwork routes — part of the Google Classroom clone UI on /classes/{school_class}
    Route::get('classes/{school_class}/classwork', [ClassworkController::class, 'index'])
        ->name('classes.classwork.index');

    Route::post('classes/{school_class}/classwork', [ClassworkController::class, 'store'])
        ->name('classes.classwork.store');

    Route::patch('classes/{school_class}/classwork/{classwork}', [ClassworkController::class, 'update'])
        ->name('classes.classwork.update');

    Route::delete('classes/{school_class}/classwork/{classwork}', [ClassworkController::class, 'destroy'])
        ->name('classes.classwork.destroy');

    // Online class take (students join an active online class) — permission gated via online-classes.take
    Route::post('classes/{school_class}/online-class/take', [ClassworkController::class, 'takeOnlineClass'])
        ->name('classes.online-class.take');

    // Generate online class (teacher only) — permission gated via online-classes.create
    Route::post('classes/{school_class}/online-class/generate', [OnlineClassController::class, 'generate'])
        ->name('classes.online-class.generate');


    Route::post('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])
        ->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])
        ->name('notifications.read-all');

    // Staff messages — view any parent-teacher conversation in the school
    Route::get('staff/messages', [StaffMessagesController::class, 'index'])
        ->name('staff.messages');
    Route::get('staff/messages/{user}/{parent?}', [StaffMessagesController::class, 'show'])
        ->name('staff.messages.thread');
    Route::post('staff/messages/{user}/{parent?}', [StaffMessagesController::class, 'store'])
        ->name('staff.messages.thread.store');

});

require __DIR__.'/auth.php';
