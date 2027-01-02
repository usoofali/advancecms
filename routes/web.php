<?php

use App\Http\Controllers\Cms\AdmissionPinCardDownloadController;
use App\Http\Controllers\Cms\IdCardPrintController;
use App\Http\Controllers\Cms\ImportTemplateDownloadController;
use App\Http\Controllers\Cms\Student\CaAttemptSubmissionController;
use App\Http\Controllers\Cms\Student\CaAttemptTimeExtensionController;
use App\Http\Controllers\ExportFilteredResultsController;
use App\Http\Controllers\PaystackController;
use App\Http\Controllers\SeoController;
use App\Livewire\Pages\Admissions\ApplicantPortal;
use App\Livewire\Pages\Admissions\Apply;
use Illuminate\Support\Facades\Route;

// Dynamic SEO endpoints (domain-aware per deployment)
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');

if (config('app.enable_landing_page', false)) {
    $vueApp = function () {
        return view('frontend.app');
    };
    Route::get('/', $vueApp)->name('home');
    Route::get('/about', $vueApp)->name('about');
    Route::get('/programs', $vueApp)->name('programs');
    Route::get('/contact', $vueApp)->name('contact');
} else {
    Route::redirect('/', '/login')->name('home');
}

// Public On-Premise Staff Lecture QR Check-In (Vue)
Route::view('/attendance/scan/{token}', 'frontend.app')->name('staff-attendance.scan')->middleware('module:attendance');

// Paystack Webhook, Return & Cancel
Route::post('paystack/webhook', [PaystackController::class, 'handleWebhook'])->name('paystack.webhook');
Route::get('paystack/return', [PaystackController::class, 'handleReturn'])->name('paystack.return');
Route::get('paystack/cancel', [PaystackController::class, 'handleCancel'])->name('paystack.cancel');
Route::get('paystack/applicant/return', [PaystackController::class, 'handleApplicantReturn'])->name('paystack.applicant.return');
Route::get('paystack/applicant/cancel', [PaystackController::class, 'handleApplicantCancel'])->name('paystack.applicant.cancel');

// Public Guest Admission Flow
Route::get('/apply', Apply::class)->name('apply');
Route::get('/applicant/portal/{application_number}', ApplicantPortal::class)->name('applicant.portal');
Route::livewire('/applicant/admission-letter/{applicant:application_number}', 'pages::cms.admissions.print-admission-letter')->name('applicant.admission-letter');
Route::livewire('/applicant/notification-letter/{applicant:application_number}', 'pages::cms.admissions.print-admission-notification')->name('applicant.notification-letter');
Route::livewire('/applicant/invoice/{studentInvoice}/print', 'pages::cms.invoices.print-invoice')->name('applicant.invoice.print');
Route::livewire('/applicant/receipt/{receipt:receipt_number}/print', 'pages::cms.admissions.print-application-receipt')->name('applicant.receipt.print');
Route::livewire('/placements/verify/{number}', 'pages::placements.verify')->name('placements.verify')->where('number', '.*');
Route::livewire('/verify-id/{idNumber}', 'pages::id-cards.verify')->name('id-cards.verify')->where('idNumber', '.*');
Route::livewire('/setup', 'pages::⚡setup')->name('setup');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::get('import-templates/{type}/{format}', ImportTemplateDownloadController::class)
        ->whereIn('type', ['staff', 'students', 'courses'])
        ->whereIn('format', ['xlsx', 'csv'])
        ->name('cms.import-templates.download');

    // Institution Management (Admin)
    Route::middleware('can:institutions.view')->group(function () {
        Route::livewire('institutions', 'pages::cms.institutions.index')->name('cms.institutions.index');
        Route::livewire('institutions/create', 'pages::cms.institutions.create')->name('cms.institutions.create')->middleware('can:institutions.create');
        Route::livewire('institutions/{institution}/edit', 'pages::cms.institutions.edit')->name('cms.institutions.edit')->middleware('can:institutions.edit');
    });

    // Department Management
    Route::middleware('can:departments.view')->group(function () {
        Route::livewire('departments', 'pages::cms.departments.index')->name('cms.departments.index');
        Route::livewire('departments/create', 'pages::cms.departments.create')->name('cms.departments.create')->middleware('can:departments.create');
        Route::livewire('departments/{department}', 'pages::cms.departments.show')->name('cms.departments.show');
        Route::livewire('departments/{department}/edit', 'pages::cms.departments.edit')->name('cms.departments.edit')->middleware('can:departments.edit');
    });

    // Grading System Management
    Route::middleware('can:grading_systems.view')->group(function () {
        Route::livewire('grading-systems', 'pages::cms.grading-systems.index')->name('cms.grading-systems.index');
        Route::livewire('grading-systems/create', 'pages::cms.grading-systems.create')->name('cms.grading-systems.create')->middleware('can:grading_systems.create');
        Route::livewire('grading-systems/{gradingSystem}/edit', 'pages::cms.grading-systems.edit')->name('cms.grading-systems.edit')->middleware('can:grading_systems.edit');
    });

    // Program Management
    Route::middleware('can:programs.view')->group(function () {
        Route::livewire('programs', 'pages::cms.programs.index')->name('cms.programs.index');
        Route::livewire('programs/create', 'pages::cms.programs.create')->name('cms.programs.create')->middleware('can:programs.create');
        Route::livewire('programs/{program}', 'pages::cms.programs.show')->name('cms.programs.show');
        Route::livewire('programs/{program}/edit', 'pages::cms.programs.edit')->name('cms.programs.edit')->middleware('can:programs.edit');
    });

    // Admissions (Staff & Admins)
    Route::middleware('can:applications.view')->group(function () {
        Route::livewire('admissions/applications', 'pages::cms.admissions.application-index')->name('cms.admissions.index');
        Route::livewire('admissions/templates', 'pages::cms.admissions.templates')->name('cms.admissions.templates');
        Route::livewire('admissions/issue-notification', 'pages::cms.admissions.issue-admission-notification')->name('cms.admissions.issue-notification');
        Route::livewire('admissions/applications/{applicant}', 'pages::cms.admissions.application-show')->name('cms.admissions.show');
    });

    // General Admission PIN Management
    Route::livewire('admissions/pins', 'pages::cms.admissions.pin-index')
        ->name('cms.admissions.pins.index')
        ->middleware('can:admission_pins.view');
    Route::livewire('admissions/pins/batches/{batch}/print', 'pages::cms.admissions.print-pins')
        ->name('cms.admissions.pins.print')
        ->middleware('can:admission_pins.print');
    Route::get('admissions/pins/{pin}/download/{format}', AdmissionPinCardDownloadController::class)
        ->whereIn('format', ['jpeg', 'pdf'])
        ->name('cms.admissions.pins.download')
        ->middleware('can:admission_pins.print');

    // Application Form Management
    Route::middleware('can:application_forms.view')->group(function () {
        Route::livewire('admissions/forms', 'pages::cms.admissions.form-index')->name('cms.admissions.forms.index');
        Route::livewire('admissions/forms/create', 'pages::cms.admissions.form-create')->name('cms.admissions.forms.create')->middleware('can:application_forms.create');
        Route::livewire('admissions/forms/{form}/edit', 'pages::cms.admissions.form-create')->name('cms.admissions.forms.edit')->middleware('can:application_forms.edit');
    });

    // Student Management
    Route::livewire('students/create', 'pages::cms.students.create')->name('cms.students.create')->middleware('can:students.create');
    Route::livewire('students/registration', 'pages::cms.students.registration')->name('cms.students.registration')->middleware('can:registrations.view');
    Route::livewire('students/manage-registrations', 'pages::cms.students.manage-registrations')->name('cms.students.manage-registrations')->middleware('can:registration_status.update');

    Route::middleware('can:registrations.bulk_print_exam_cards')->group(function () {
        Route::livewire('students/exam-cards', 'pages::cms.students.bulk-exam-cards')->name('cms.students.bulk-exam-cards');
        Route::livewire('students/exam-cards/print', 'pages::cms.students.print-bulk-exam-cards')->name('cms.students.bulk-exam-cards.print');
    });

    Route::middleware('can:students.view_dept')->group(function () {
        Route::livewire('students', 'pages::cms.students.index')->name('cms.students.index');
        Route::livewire('alumni', 'pages::cms.alumni.index')->name('cms.alumni.index');
        Route::livewire('students/print', 'pages::cms.students.print-list')->name('cms.students.print');
        Route::livewire('students/{student}', 'pages::cms.students.show')->name('cms.students.show');
        Route::livewire('students/{student}/admission-letter', 'pages::cms.students.print-admission-letter')->name('cms.students.admission-letter');
        Route::livewire('students/{student}/edit', 'pages::cms.students.edit')->name('cms.students.edit');
    });

    Route::livewire('portal/registration', 'pages::cms.students.portal-registration')->name('cms.students.portal-registration')->middleware('can:registrations.view_personal');
    Route::livewire('portal/course-form', 'pages::cms.students.course-form')->name('cms.students.course-form')->middleware('auth');
    Route::livewire('portal/exam-card', 'pages::cms.students.exam-card')->name('cms.students.exam-card')->middleware('auth');
    Route::livewire('portal/my-lecturers', 'pages::cms.students.my-lecturers')->name('cms.students.my-lecturers')->middleware('can:registrations.view_personal');
    Route::livewire('portal/invoices', 'pages::cms.students.portal-invoices')->name('cms.students.portal-invoices')->middleware(['auth', 'can:invoices.view_personal']);

    // Course Management
    Route::livewire('courses', 'pages::cms.courses.index')->name('cms.courses.index');
    Route::livewire('courses/my-allocations', 'pages::cms.courses.my-allocations')->name('cms.courses.my-allocations')->middleware('can:courses.view_assigned');

    Route::middleware('can:courses.view')->group(function () {
        Route::livewire('courses/create', 'pages::cms.courses.create')->name('cms.courses.create')->middleware('can:courses.create');
        Route::livewire('courses/allocations', 'pages::cms.courses.allocations')->name('cms.courses.allocations');
        Route::livewire('courses/allocations/print', 'pages::cms.courses.print-allocations')->name('cms.courses.allocations.print');
        Route::livewire('courses/{course}', 'pages::cms.courses.show')->name('cms.courses.show');
        Route::livewire('courses/{course}/edit', 'pages::cms.courses.edit')->name('cms.courses.edit')->middleware('can:courses.edit');
    });

    // Lecture Timetables
    Route::middleware('can:timetables.view')->group(function () {
        Route::livewire('timetables', 'pages::cms.timetables.index')->name('cms.timetables.index');
    });
    Route::middleware('can:timetables.view_personal')->group(function () {
        Route::livewire('timetables/my-schedule', 'pages::cms.timetables.my-timetable')->name('cms.timetables.my-timetable');
    });
    Route::livewire('timetables/print', 'pages::cms.timetables.print-timetable')->name('cms.timetables.print');

    // Attendance
    Route::middleware('module:attendance')->group(function () {
        Route::middleware('can:attendance.take')->group(function () {
            Route::livewire('attendance/take', 'pages::cms.attendance.take')->name('cms.attendance.take');
        });
        Route::middleware('can:attendance.view_history')->group(function () {
            Route::livewire('attendance/history', 'pages::cms.attendance.history')->name('cms.attendance.history');
        });
        Route::middleware('can:attendance.manage')->group(function () {
            Route::livewire('attendance/manage', 'pages::cms.attendance.manage')->name('cms.attendance.manage');
        });
        Route::middleware('can:attendance.view_own')->group(function () {
            Route::livewire('attendance/my-participation', 'pages::cms.attendance.student-view')->name('cms.attendance.participation');
        });
        Route::middleware('can:staff_attendance.view_own')->group(function () {
            Route::livewire('attendance/staff/history', 'pages::cms.attendance.staff-history')->name('cms.staff-attendance.history');
        });
        Route::middleware('can:staff_attendance.manage')->group(function () {
            Route::livewire('attendance/staff/manage', 'pages::cms.attendance.staff-manage')->name('cms.staff-attendance.manage');
            Route::livewire('attendance/staff/qr/{point}/print', 'pages::cms.attendance.qr-poster')->name('cms.staff-attendance.qr-poster');
        });
    });

    // Academic Sessions
    Route::livewire('sessions', 'pages::cms.sessions.index')->name('cms.sessions.index')->middleware('can:academic_sessions.view');

    // Staff Management
    Route::middleware('can:staff.view')->group(function () {
        Route::livewire('staff', 'pages::cms.staff.index')->name('cms.staff.index');
        Route::livewire('staff/create', 'pages::cms.staff.create')->name('cms.staff.create')->middleware('can:staff.create');
        Route::livewire('staff/{staff}', 'pages::cms.staff.show')->name('cms.staff.show');
        Route::livewire('staff/{staff}/edit', 'pages::cms.staff.edit')->name('cms.staff.edit')->middleware('can:staff.edit');
    });

    // Results
    Route::livewire('results', 'pages::cms.results.index')->name('cms.results.index')->middleware('can:results.view_dept');
    Route::get('results/export/csv', ExportFilteredResultsController::class)
        ->name('cms.results.export.csv')
        ->middleware('can:results.view_dept');
    Route::livewire('results/export', 'pages::cms.results.export')->name('cms.results.export')->middleware('can:results.view_dept');
    Route::livewire('results/entry', 'pages::cms.results.entry')->name('cms.results.entry')->middleware('can:results.enter');
    Route::livewire('results/portal', 'pages::cms.results.portal')->name('cms.results.portal')->middleware('can:results.view_personal');
    Route::livewire('results/transcripts', 'pages::cms.results.transcript-manager')->name('cms.results.transcripts')->middleware('can:reports.generate');

    // System Activity Logs
    Route::livewire('activity-logs', 'pages::cms.activity-logs')->name('cms.activity-logs')->middleware('can:activity_logs.view');

    // Finance Management
    Route::prefix('invoices')->name('cms.invoices.')->group(function () {
        Route::livewire('/', 'pages::cms.invoices.invoice-index')->name('index')->middleware('can:invoices.view');
        Route::livewire('/bank-accounts', 'pages::cms.invoices.bank-accounts')->name('bank-accounts')->middleware('can:bank_accounts.view');
        Route::livewire('/create', 'pages::cms.invoices.invoice-create')->name('create')->middleware('can:invoices.create');
        Route::livewire('/{invoice}/edit', 'pages::cms.invoices.invoice-create')->name('edit')->middleware('can:invoices.edit');
        Route::livewire('/{invoice}/students', 'pages::cms.invoices.student-invoices')->name('students')->middleware('can:invoices.view');
        Route::livewire('/{invoice}/print-report', 'pages::cms.invoices.print-invoice-report')->name('print-report')->middleware('can:invoices.print_report');
        Route::livewire('/payments', 'pages::cms.invoices.payment-index')->name('payments')->middleware('can:payments.view');
        Route::livewire('/receipt/{receipt:receipt_number}/print', 'pages::cms.invoices.print-receipt')->name('receipt.print')->middleware('auth');
        Route::livewire('/{studentInvoice}/print', 'pages::cms.invoices.print-invoice')->name('print')->middleware('auth');
    });

    // Lecturer Attendance Payments
    Route::middleware(['module:attendance', 'can:attendance_payments.process'])->group(function () {
        Route::livewire('finance/attendance-payments', 'pages::cms.attendance.manage-payments')->name('cms.attendance.payments');
    });
    // ID Card Management
    Route::group(['prefix' => 'id-cards', 'as' => 'cms.id-cards.'], function () {
        Route::livewire('request', 'cms.id-cards.request-card')->name('request')->middleware('can:id_cards.request');
        Route::livewire('manage', 'cms.id-cards.manage-id-cards')->name('manage')->middleware('can:staff.view');
        Route::livewire('templates', 'cms.id-cards.manage-templates')->name('templates')->middleware('can:id_cards.manage');
        Route::get('print/{data}', [IdCardPrintController::class, 'show'])->name('print')->middleware('can:staff.view');
    });

    // Student Placements Module
    Route::prefix('placements')->name('cms.placements.')->middleware('module:placements')->group(function () {
        // Shared Print Route
        Route::livewire('/documents/print/{doc}', 'pages::cms.placements.print')->name('print')->where('doc', '.*');

        // Admin
        Route::livewire('/', 'admin.placements.index')->name('index')->middleware('can:placements.view');
        Route::livewire('/manage', 'admin.placements.manage')->name('manage')->middleware('can:placements.manage');
        Route::livewire('/supervisors', 'admin.placements.supervisors')->name('supervisors')->middleware('can:placements.supervisors');
        Route::livewire('/reports', 'admin.placements.reports')->name('reports')->middleware('can:placements.reports');
        Route::livewire('/reports/print', 'pages::cms.placements.print-report')->name('print-report')->middleware('can:placements.reports');
        Route::livewire('/organizations', 'admin.placements.organizations')->name('organizations')->middleware('can:placements.organizations');
        Route::livewire('/types', 'admin.placements.types')->name('types')->middleware('can:placements.types');
        Route::livewire('/templates', 'admin.placements.templates')->name('templates')->middleware('can:placements.templates');

        // Lecturer / Supervisor
        Route::livewire('/my-supervisions', 'lecturer.placements.my-supervisions')->name('my-supervisions')->middleware('can:placements.supervise');

        // Student
        Route::prefix('student')->name('student.')->group(function () {
            Route::livewire('/', 'student.placements.index')->name('index')->middleware('can:placements.view_personal');
        });
    });

    // Academic Projects Module
    Route::prefix('projects')->name('cms.projects.')->middleware('module:academic_projects')->group(function () {
        // Coordinator / Admin Management
        Route::livewire('/', 'admin.projects.manage')->name('index')->middleware('can:projects.view');
        Route::livewire('/sessions', 'admin.projects.sessions')->name('sessions')->middleware('can:projects.manage_sessions');
        Route::livewire('/reports', 'admin.projects.reports')->name('reports')->middleware('can:projects.reports');
        Route::livewire('/reports/print', 'pages::cms.projects.print-report')->name('print-report')->middleware('can:projects.reports');

        // Supervisor / Lecturer Workspace
        Route::livewire('/my-supervisions', 'lecturer.projects.my-supervisions')->name('my-supervisions')->middleware('can:projects.supervise');

        // Student Portal
        Route::prefix('student')->name('student.')->group(function () {
            Route::livewire('/', 'student.projects.index')->name('index')->middleware('can:projects.view_personal');
        });

        // Project Detail Workspace
        Route::livewire('/{project}', 'pages::cms.projects.show')->name('show')->middleware('auth');
    });

    // CBT Examinations
    Route::prefix('cbt')->name('cms.cbt.')->middleware('module:cbt_exams')->group(function () {
        Route::livewire('exams', 'pages::cms.cbt.exams')->name('exams')->middleware('can:cbt_exams.view');
        Route::livewire('pin-access', 'pages::cms.cbt.pin-access')->name('pin-access')->middleware('can:cbt_pin_access.manage');
        Route::livewire('questions', 'pages::cms.cbt.questions')->name('questions')->middleware('can:cbt_questions.view');
        Route::livewire('sync', 'pages::cms.cbt.sync')->name('sync')->middleware('can:cbt_sync.view');
        Route::livewire('results', 'pages::cms.cbt.results')->name('results')->middleware('can:cbt_results.view');
    });

    // CA Tests
    Route::prefix('ca-tests')->name('cms.ca-tests.')->group(function () {
        // Lecturer Portal
        Route::prefix('lecturer')->name('lecturer.')->middleware('can:ca_tests.view')->group(function () {
            Route::livewire('/', 'pages::cms.ca-tests.lecturer.index')->name('index');
            Route::livewire('/create', 'pages::cms.ca-tests.lecturer.create')->name('create');
            Route::livewire('/questions', 'pages::cms.ca-tests.lecturer.questions')->name('questions');
            Route::livewire('/results', 'pages::cms.ca-tests.lecturer.results')->name('results');
            Route::livewire('/leaderboard', 'pages::cms.ca-tests.lecturer.leaderboard')->name('leaderboard');
            Route::livewire('/access', 'pages::cms.ca-tests.lecturer.access')->name('access');
        });
        // Student Portal
        Route::prefix('student')->name('student.')->middleware('can:registrations.view_personal')->group(function () {
            Route::livewire('/', 'pages::cms.ca-tests.student.index')->name('index');
            Route::livewire('/attempt', 'pages::cms.ca-tests.student.attempt')->name('attempt');
            Route::post('/attempt/{attempt}/submit', CaAttemptSubmissionController::class)->name('attempt.submit');
            Route::post('/attempt/{attempt}/extend-time', CaAttemptTimeExtensionController::class)->name('attempt.extend-time');
            Route::livewire('/leaderboard', 'pages::cms.ca-tests.student.leaderboard')->name('leaderboard');
        });
    });

    // Inventory Management
    Route::prefix('inventory')->name('cms.inventory.')->middleware('module:inventory')->group(function () {
        Route::livewire('/', 'pages::cms.inventory.index')->name('index')->middleware('can:inventory.view');
        Route::livewire('/catalogue', 'pages::cms.inventory.catalogue')->name('catalogue')->middleware('can:inventory_items.view');
        Route::livewire('/locations', 'pages::cms.inventory.locations')->name('locations')->middleware('can:inventory_locations.view');
        Route::livewire('/reconcile', 'pages::cms.inventory.reconcile')->name('reconcile')->middleware('can:inventory.reconcile');
        Route::livewire('/reports', 'pages::cms.inventory.reports')->name('reports')->middleware('can:inventory.reports');
        Route::livewire('/reports/print', 'pages::cms.inventory.print-report')->name('print-report')->middleware('can:inventory.reports');
    });

    // Payroll Management
    Route::prefix('payroll')->name('cms.payroll.')->middleware('module:payroll')->group(function () {
        Route::livewire('/', 'pages::cms.payroll.index')->name('index')->middleware('can:payroll.view');
        Route::livewire('/settings', 'pages::cms.payroll.settings')->name('settings')->middleware('can:payroll.manage');
        Route::livewire('/staff', 'pages::cms.payroll.staff')->name('staff')->middleware('can:payroll.manage');
        Route::livewire('/loans', 'pages::cms.payroll.loans')->name('loans')->middleware('can:payroll.view');
        Route::livewire('/runs', 'pages::cms.payroll.runs')->name('runs')->middleware('can:payroll.view');
        Route::livewire('/runs/{run}/bank-schedule', 'pages::cms.payroll.bank-schedule')->name('bank-schedule')->middleware('can:payroll.reports');
        Route::livewire('/runs/{run}/department-sheet', 'pages::cms.payroll.department-sheet')->name('department-sheet')->middleware('can:payroll.reports');
        Route::livewire('/payslips', 'pages::cms.payroll.payslip')->name('my-payslips')->middleware('can:payroll.view_own_payslip');
        Route::livewire('/payslip/{item}', 'pages::cms.payroll.payslip')->name('payslip');
    });

    // Examination Booklets Module
    Route::prefix('booklets')->name('cms.booklets.')->middleware('module:booklets')->group(function () {
        Route::livewire('/', 'pages::cms.booklets.index')->name('index')->middleware('can:booklets.view');
        Route::livewire('/templates', 'pages::cms.booklets.templates')->name('templates')->middleware('can:booklets.manage_templates');
        Route::livewire('/attendance', 'pages::cms.booklets.attendance')->name('attendance')->middleware('can:booklets.view');
        Route::livewire('/serials', 'pages::cms.booklets.serials')->name('serials')->middleware('can:booklets.view');
        Route::livewire('/batches/{batch}/print', 'pages::cms.booklets.print')->name('print')->middleware('can:booklets.view');
        Route::livewire('/attendance/print', 'pages::cms.booklets.print-attendance')->name('print-attendance')->middleware('can:booklets.view');
    });
});

require __DIR__.'/settings.php';
