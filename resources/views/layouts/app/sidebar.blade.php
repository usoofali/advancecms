<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">

<head>
    @include('partials.head')
</head>

<body class="min-h-screen print:min-h-0 print:h-auto print:block theme-textured-bg antialiased text-zinc-900 dark:text-zinc-100">
    <flux:sidebar sticky collapsible="mobile"
        class="max-h-dvh overflow-hidden border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 print:hidden">
        <flux:sidebar.header class="shrink-0">
            <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
            <flux:sidebar.collapse class="lg:hidden" />
        </flux:sidebar.header>

        <flux:sidebar.nav class="flex-1 min-h-0 overflow-y-auto custom-scrollbar">
            @canany(['dashboard.view'])
                <flux:sidebar.group :heading="__('Overview')" class="grid">
                    @can('dashboard.view')
                        <flux:sidebar.item icon="home" icon:class="text-sky-500 dark:text-sky-400" :href="route('dashboard')"
                            :current="request()->routeIs('dashboard')" wire:navigate>
                            {{ __('Dashboard') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany

            @canany(['institutions.view', 'departments.view', 'programs.view', 'staff.view', 'id_cards.manage', 'grading_systems.view', 'academic_sessions.view', 'system.manage', 'activity_logs.view'])
                <flux:sidebar.group :heading="__('Administration')" class="grid" expandable expanded="false">
                    @can('institutions.view')
                        <flux:sidebar.item icon="building-office-2" icon:class="text-indigo-500 dark:text-indigo-400"
                            :href="route('cms.institutions.index')" :current="request()->routeIs('cms.institutions.*')"
                            wire:navigate>
                            {{ __('Institutions') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('departments.view')
                        <flux:sidebar.item icon="square-3-stack-3d" icon:class="text-purple-500 dark:text-purple-400"
                            :href="route('cms.departments.index')" :current="request()->routeIs('cms.departments.*')"
                            wire:navigate>
                            {{ __('Departments') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('programs.view')
                        <flux:sidebar.item icon="academic-cap" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.programs.index')" :current="request()->routeIs('cms.programs.*')" wire:navigate>
                            {{ __('Programs') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('staff.view')
                        <flux:sidebar.item icon="user-group" icon:class="text-teal-500 dark:text-teal-400"
                            :href="route('cms.staff.index')" :current="request()->routeIs('cms.staff.*')" wire:navigate>
                            {{ __('Staff') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('id_cards.manage')
                        <flux:sidebar.item icon="identification" icon:class="text-cyan-500 dark:text-cyan-400"
                            :href="route('cms.id-cards.manage')" :current="request()->routeIs('cms.id-cards.manage')"
                            wire:navigate>
                            {{ __('ID Card Management') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="swatch" icon:class="text-fuchsia-500 dark:text-fuchsia-400"
                            :href="route('cms.id-cards.templates')" :current="request()->routeIs('cms.id-cards.templates')"
                            wire:navigate>
                            {{ __('ID Card Templates') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('academic_sessions.view')
                        <flux:sidebar.item icon="calendar-date-range" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.sessions.index')" :current="request()->routeIs('cms.sessions.*')" wire:navigate>
                            {{ __('Sessions') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('grading_systems.view')
                        <flux:sidebar.item icon="chart-bar" icon:class="text-violet-500 dark:text-violet-400"
                            :href="route('cms.grading-systems.index')" :current="request()->routeIs('cms.grading-systems.*')"
                            wire:navigate>
                            {{ __('Grading Systems') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('activity_logs.view')
                        <flux:sidebar.item icon="clock" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.activity-logs')" :current="request()->routeIs('cms.activity-logs')" wire:navigate>
                            {{ __('Activity Logs') }}
                        </flux:sidebar.item>
                    @endcan

                </flux:sidebar.group>
            @endcanany

            @canany(['applications.view', 'application_forms.view', 'applications.notify', 'students.create', 'admission_pins.view'])
                <flux:sidebar.group :heading="__('Admissions')" class="grid" expandable expanded="false">
                    @can('students.create')
                        <flux:sidebar.item icon="user-plus" icon:class="text-blue-500 dark:text-blue-400"
                            :href="route('cms.students.create')" :current="request()->routeIs('cms.students.create')"
                            wire:navigate>
                            {{ __('Enrol Student') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('applications.view')
                        <flux:sidebar.item icon="document-magnifying-glass" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.admissions.index')"
                            :current="request()->routeIs('cms.admissions.index') || request()->routeIs('cms.admissions.show')"
                            wire:navigate>
                            {{ __('Applications') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('applications.notify')
                        <flux:sidebar.item icon="document-text" icon:class="text-orange-500 dark:text-orange-400"
                            :href="route('cms.admissions.issue-notification')"
                            :current="request()->routeIs('cms.admissions.issue-notification')" wire:navigate>
                            {{ __('Admission Notification') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="pencil-square" icon:class="text-purple-500 dark:text-purple-400"
                            :href="route('cms.admissions.templates')"
                            :current="request()->routeIs('cms.admissions.templates')" wire:navigate>
                            {{ __('Letter Templates') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('application_forms.view')
                        <flux:sidebar.item icon="document-plus" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.admissions.forms.index')" :current="request()->routeIs('cms.admissions.forms.*')"
                            wire:navigate>
                            {{ __('Admission Forms') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('admission_pins.view')
                        <flux:sidebar.item icon="ticket" icon:class="text-cyan-500 dark:text-cyan-400"
                            :href="route('cms.admissions.pins.index')" :current="request()->routeIs('cms.admissions.pins.*')"
                            wire:navigate>
                            {{ __('Admission PINs') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany

            @canany(['students.view_dept', 'registrations.view', 'registration_status.update', 'registrations.view_personal', 'registrations.print_form', 'registrations.print_exam_card', 'registrations.bulk_print_exam_cards', 'students.view_lecturers', 'placements.view_personal', 'projects.view_personal', 'id_cards.request'])
                <flux:sidebar.group :heading="__('Academics')" class="grid" expandable expanded="false">
                    @can('students.view_dept')
                        <flux:sidebar.item icon="users" icon:class="text-indigo-500 dark:text-indigo-400"
                            :href="route('cms.students.index')"
                            :current="request()->routeIs('cms.students.index') || request()->routeIs('cms.students.create') || request()->routeIs('cms.students.edit')"
                            wire:navigate>
                            {{ __('Students') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="academic-cap" icon:class="text-violet-500 dark:text-violet-400"
                            :href="route('cms.alumni.index')" :current="request()->routeIs('cms.alumni.index')" wire:navigate>
                            {{ __('Alumni') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('registrations.view')
                        <flux:sidebar.item icon="clipboard-document-check" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.students.registration')"
                            :current="request()->routeIs('cms.students.registration')" wire:navigate>
                            {{ __('Course Registration') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('registration_status.update')
                        <flux:sidebar.item icon="lock-closed" icon:class="text-rose-500 dark:text-rose-400"
                            :href="route('cms.students.manage-registrations')"
                            :current="request()->routeIs('cms.students.manage-registrations')" wire:navigate>
                            {{ __('Manage Registrations') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('registrations.view_personal')
                        <flux:sidebar.item icon="clipboard-document-check" icon:class="text-teal-500 dark:text-teal-400"
                            :href="route('cms.students.portal-registration')"
                            :current="request()->routeIs('cms.students.portal-registration')" wire:navigate>
                            {{ __('My Courses') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('registrations.print_form')
                        <flux:sidebar.item icon="document-text" icon:class="text-sky-500 dark:text-sky-400"
                            :href="route('cms.students.course-form')" :current="request()->routeIs('cms.students.course-form')"
                            wire:navigate>
                            {{ __('Course Form') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('registrations.print_exam_card')
                        <flux:sidebar.item icon="identification" icon:class="text-purple-500 dark:text-purple-400"
                            :href="route('cms.students.exam-card')" :current="request()->routeIs('cms.students.exam-card')"
                            wire:navigate>
                            {{ __('Exam Card') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('registrations.bulk_print_exam_cards')
                        <flux:sidebar.item icon="printer" icon:class="text-purple-500 dark:text-purple-400"
                            :href="route('cms.students.bulk-exam-cards')"
                            :current="request()->routeIs('cms.students.bulk-exam-cards*')" wire:navigate>
                            {{ __('Bulk Exam Cards') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('students.view_lecturers')
                        <flux:sidebar.item icon="user-circle" icon:class="text-pink-500 dark:text-pink-400"
                            :href="route('cms.students.my-lecturers')"
                            :current="request()->routeIs('cms.students.my-lecturers')" wire:navigate>
                            {{ __('My Lecturers') }}
                        </flux:sidebar.item>
                    @endcan

                    @if (config('modules.placements'))
                        @can('placements.view_personal')
                            <flux:sidebar.item icon="briefcase" icon:class="text-cyan-500 dark:text-cyan-400"
                                :href="route('cms.placements.student.index')"
                                :current="request()->routeIs('cms.placements.student.index')" wire:navigate>
                                {{ __('My Placements') }}
                            </flux:sidebar.item>
                        @endcan
                    @endif

                    @if (config('modules.academic_projects'))
                        @can('projects.view_personal')
                            <flux:sidebar.item icon="academic-cap" icon:class="text-purple-500 dark:text-purple-400"
                                :href="route('cms.projects.student.index')"
                                :current="request()->routeIs('cms.projects.student.index')" wire:navigate>
                                {{ __('My Project') }}
                            </flux:sidebar.item>
                        @endcan
                    @endif

                    @can('id_cards.request')
                        <flux:sidebar.item icon="identification" icon:class="text-lime-500 dark:text-lime-400"
                            :href="route('cms.id-cards.request')" :current="request()->routeIs('cms.id-cards.request')"
                            wire:navigate>
                            {{ __('Request ID Card') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany

            @canany(['courses.view', 'courses.view_dept', 'courses.allocate', 'courses.view_assigned'])
                <flux:sidebar.group :heading="__('Courses')" class="grid" expandable expanded="false">
                    @canany(['courses.view', 'courses.view_dept'])
                        <flux:sidebar.item icon="book-open" icon:class="text-blue-500 dark:text-blue-400"
                            :href="route('cms.courses.index')"
                            :current="request()->routeIs('cms.courses.index') || request()->routeIs('cms.courses.create') || request()->routeIs('cms.courses.edit')"
                            wire:navigate>
                            {{ __('Courses') }}
                        </flux:sidebar.item>
                    @endcanany

                    @can('courses.allocate')
                        <flux:sidebar.item icon="clipboard-document-check" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.courses.allocations')" :current="request()->routeIs('cms.courses.allocations')"
                            wire:navigate>
                            {{ __('Manage Allocations') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('courses.view_assigned')
                        <flux:sidebar.item icon="clipboard-document-check" icon:class="text-fuchsia-500 dark:text-fuchsia-400"
                            :href="route('cms.courses.my-allocations')"
                            :current="request()->routeIs('cms.courses.my-allocations')" wire:navigate>
                            {{ __('My Allocations') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany

            @canany(['timetables.view', 'timetables.view_personal'])
                <flux:sidebar.group :heading="__('Timetables')" class="grid" expandable expanded="false">
                    @can('timetables.view')
                        <flux:sidebar.item icon="calendar" icon:class="text-indigo-500 dark:text-indigo-400"
                            :href="route('cms.timetables.index')" :current="request()->routeIs('cms.timetables.index')"
                            wire:navigate>
                            {{ __('Lecture Timetables') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('timetables.view_personal')
                        <flux:sidebar.item icon="clock" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.timetables.my-timetable')"
                            :current="request()->routeIs('cms.timetables.my-timetable')" wire:navigate>
                            {{ __('My Timetable') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany

            @if (config('modules.placements'))
                @canany(['placements.view', 'placements.organizations', 'placements.types', 'placements.manage', 'placements.supervisors', 'placements.supervise', 'placements.reports', 'placements.templates'])
                    <flux:sidebar.group :heading="__('Placements')" class="grid" expandable expanded="false">
                    @can('placements.view')
                        <flux:sidebar.item icon="chart-bar" icon:class="text-cyan-500 dark:text-cyan-400"
                            :href="route('cms.placements.index')" :current="request()->routeIs('cms.placements.index')"
                            wire:navigate>
                            {{ __('Dashboard') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('placements.organizations')
                        <flux:sidebar.item icon="building-office" icon:class="text-indigo-500 dark:text-indigo-400"
                            :href="route('cms.placements.organizations')"
                            :current="request()->routeIs('cms.placements.organizations')" wire:navigate>
                            {{ __('Organizations') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('placements.types')
                        <flux:sidebar.item icon="tag" icon:class="text-pink-500 dark:text-pink-400"
                            :href="route('cms.placements.types')" :current="request()->routeIs('cms.placements.types')"
                            wire:navigate>
                            {{ __('Types') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('placements.manage')
                        <flux:sidebar.item icon="briefcase" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.placements.manage')" :current="request()->routeIs('cms.placements.manage')"
                            wire:navigate>
                            {{ __('Management') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('placements.supervisors')
                        <flux:sidebar.item icon="user-group" icon:class="text-teal-500 dark:text-teal-400"
                            :href="route('cms.placements.supervisors')"
                            :current="request()->routeIs('cms.placements.supervisors')" wire:navigate>
                            {{ __('Supervisors') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('placements.supervise')
                        <flux:sidebar.item icon="clipboard-document-check" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.placements.my-supervisions')"
                            :current="request()->routeIs('cms.placements.my-supervisions')" wire:navigate>
                            {{ __('My Supervisions') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('placements.reports')
                        <flux:sidebar.item icon="document-text" icon:class="text-sky-500 dark:text-sky-400"
                            :href="route('cms.placements.reports')" :current="request()->routeIs('cms.placements.reports')"
                            wire:navigate>
                            {{ __('Reports') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('placements.templates')
                        <flux:sidebar.item icon="document-duplicate" icon:class="text-purple-500 dark:text-purple-400"
                            :href="route('cms.placements.templates')" :current="request()->routeIs('cms.placements.templates')"
                            wire:navigate>
                            {{ __('Letter Templates') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany
            @endif

            @if (config('modules.academic_projects'))
                @canany(['projects.view', 'projects.manage_sessions', 'projects.supervise', 'projects.reports'])
                    <flux:sidebar.group :heading="__('Projects')" class="grid" expandable expanded="false">
                    @can('projects.view')
                        <flux:sidebar.item icon="academic-cap" icon:class="text-indigo-500 dark:text-indigo-400"
                            :href="route('cms.projects.index')" :current="request()->routeIs('cms.projects.index') || request()->routeIs('cms.projects.show')"
                            wire:navigate>
                            {{ __('Management') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('projects.manage_sessions')
                        <flux:sidebar.item icon="calendar-date-range" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.projects.sessions')" :current="request()->routeIs('cms.projects.sessions')"
                            wire:navigate>
                            {{ __('Sessions') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('projects.supervise')
                        <flux:sidebar.item icon="clipboard-document-check" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.projects.my-supervisions')" :current="request()->routeIs('cms.projects.my-supervisions')"
                            wire:navigate>
                            {{ __('My Supervisions') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('projects.reports')
                        <flux:sidebar.item icon="document-text" icon:class="text-sky-500 dark:text-sky-400"
                            :href="route('cms.projects.reports')" :current="request()->routeIs('cms.projects.reports') || request()->routeIs('cms.projects.print-report')"
                            wire:navigate>
                            {{ __('Reports') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany
            @endif

            @if (config('modules.cbt_exams'))
                @canany(['cbt_exams.view', 'cbt_pin_access.manage', 'cbt_questions.view', 'cbt_sync.view', 'cbt_results.view'])
                    <flux:sidebar.group :heading="__('CBT Exams')" class="grid" expandable expanded="false">
                    @can('cbt_exams.view')
                        <flux:sidebar.item icon="clipboard-document-list" icon:class="text-rose-500 dark:text-rose-400"
                            :href="route('cms.cbt.exams')" :current="request()->routeIs('cms.cbt.exams*')" wire:navigate>
                            {{ __('Manage Exams') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('cbt_pin_access.manage')
                        <flux:sidebar.item icon="key" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.cbt.pin-access')" :current="request()->routeIs('cms.cbt.pin-access*')"
                            wire:navigate>
                            {{ __('PIN Access Control') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('cbt_questions.view')
                        <flux:sidebar.item icon="question-mark-circle" icon:class="text-sky-500 dark:text-sky-400"
                            :href="route('cms.cbt.questions')" :current="request()->routeIs('cms.cbt.questions*')"
                            wire:navigate>
                            {{ __('Question Bank') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('cbt_sync.view')
                        <flux:sidebar.item icon="arrows-right-left" icon:class="text-indigo-500 dark:text-indigo-400"
                            :href="route('cms.cbt.sync')" :current="request()->routeIs('cms.cbt.sync*')" wire:navigate>
                            {{ __('Sync Hub') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('cbt_results.view')
                        <flux:sidebar.item icon="check-badge" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.cbt.results')" :current="request()->routeIs('cms.cbt.results*')" wire:navigate>
                            {{ __('Review Results') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany
            @endif

            @canany(['ca_tests.view', 'courses.view_assigned', 'courses.view_dept', 'registrations.view_personal'])
                <flux:sidebar.group :heading="__('Online C.A')" class="grid" expandable expanded="false">
                    @canany(['ca_tests.view', 'courses.view_assigned', 'courses.view_dept'])
                        <flux:sidebar.item icon="document-text" icon:class="text-violet-500 dark:text-violet-400"
                            :href="route('cms.ca-tests.lecturer.index')"
                            :current="request()->routeIs('cms.ca-tests.lecturer.*') && !request()->routeIs('cms.ca-tests.lecturer.results')"
                            wire:navigate>
                            {{ __('Manage C.A Tests') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="chart-bar" icon:class="text-teal-500 dark:text-teal-400"
                            :href="route('cms.ca-tests.lecturer.results')"
                            :current="request()->routeIs('cms.ca-tests.lecturer.results')" wire:navigate>
                            {{ __('C.A Test Results') }}
                        </flux:sidebar.item>
                    @endcanany

                    @can('registrations.view_personal')
                        <flux:sidebar.item icon="pencil-square" icon:class="text-blue-500 dark:text-blue-400"
                            :href="route('cms.ca-tests.student.index')" :current="request()->routeIs('cms.ca-tests.student.*')"
                            wire:navigate>
                            {{ __('My C.A Tests') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany

            @canany(['results.enter', 'results.view_dept', 'reports.generate', 'results.view_personal'])
                <flux:sidebar.group :heading="__('Results')" class="grid" expandable expanded="false">
                    @can('results.enter')
                        <flux:sidebar.item icon="pencil-square" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.results.entry')" :current="request()->routeIs('cms.results.entry')" wire:navigate>
                            {{ __('Enter Results') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('results.view_dept')
                        <flux:sidebar.item icon="chart-bar" icon:class="text-blue-500 dark:text-blue-400"
                            :href="route('cms.results.index')" :current="request()->routeIs('cms.results.index')" wire:navigate>
                            {{ __('View Results') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('reports.generate')
                        <flux:sidebar.item icon="academic-cap" icon:class="text-purple-500 dark:text-purple-400"
                            :href="route('cms.results.transcripts')" :current="request()->routeIs('cms.results.transcripts')"
                            wire:navigate>
                            {{ __('Transcript') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('results.view_personal')
                        <flux:sidebar.item icon="identification" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.results.portal')" :current="request()->routeIs('cms.results.portal')"
                            wire:navigate>
                            {{ __('Exam Results') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany

            @canany(['invoices.view', 'bank_accounts.view', 'payments.view', 'payments.verify', 'invoices.view_personal'])
                <flux:sidebar.group :heading="__('Finance')" class="grid" expandable expanded="false">
                    @can('invoices.view')
                        <flux:sidebar.item icon="banknotes" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.invoices.index')"
                            :current="request()->routeIs('cms.invoices.index') || request()->routeIs('cms.invoices.create') || request()->routeIs('cms.invoices.edit') || request()->routeIs('cms.invoices.students')"
                            wire:navigate>
                            {{ __('Invoices') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('bank_accounts.view')
                        <flux:sidebar.item icon="building-library" icon:class="text-sky-500 dark:text-sky-400"
                            :href="route('cms.invoices.bank-accounts')"
                            :current="request()->routeIs('cms.invoices.bank-accounts')"
                            wire:navigate>
                            {{ __('Bank Accounts') }}
                        </flux:sidebar.item>
                    @endcan

                    @canany(['payments.view', 'payments.verify'])
                        <flux:sidebar.item icon="check-badge" icon:class="text-teal-500 dark:text-teal-400"
                            :href="route('cms.invoices.payments')" :current="request()->routeIs('cms.invoices.payments')"
                            wire:navigate>
                            {{ __('Verify Payments') }}
                        </flux:sidebar.item>
                    @endcanany

                    @can('invoices.view_personal')
                        <flux:sidebar.item icon="credit-card" icon:class="text-cyan-500 dark:text-cyan-400"
                            :href="route('cms.students.portal-invoices')"
                            :current="request()->routeIs('cms.students.portal-invoices')" wire:navigate>
                            {{ __('My Invoices') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany

            @if (config('modules.attendance'))
                @canany(['attendance.take', 'attendance.manage', 'attendance.view_history', 'attendance.view_own', 'staff_attendance.view_own', 'staff_attendance.manage', 'attendance_payments.process'])
                    <flux:sidebar.group :heading="__('Attendance')" class="grid" expandable :expanded="request()->routeIs('cms.attendance.*', 'cms.staff-attendance.*') ? 'true' : 'false'">
                    @can('staff_attendance.manage')
                        <flux:sidebar.item icon="qr-code" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.staff-attendance.manage')" :current="request()->routeIs('cms.staff-attendance.manage')"
                            wire:navigate>
                            {{ __('Manage Staff Attendance') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('staff_attendance.view_own')
                        <flux:sidebar.item icon="clipboard-document-check" icon:class="text-teal-500 dark:text-teal-400"
                            :href="route('cms.staff-attendance.history')" :current="request()->routeIs('cms.staff-attendance.history')"
                            wire:navigate>
                            {{ __('My Lecture Attendance') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('attendance_payments.process')
                        <flux:sidebar.item icon="banknotes" icon:class="text-green-500 dark:text-green-400"
                            :href="route('cms.attendance.payments')" :current="request()->routeIs('cms.attendance.payments')"
                            wire:navigate>
                            {{ __('Lecturer Payment Rates') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('attendance.take')
                        <flux:sidebar.item icon="check-badge" icon:class="text-blue-500 dark:text-blue-400"
                            :href="route('cms.attendance.take')" :current="request()->routeIs('cms.attendance.take')"
                            wire:navigate>
                            {{ __('Take Attendance') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('attendance.manage')
                        <flux:sidebar.item icon="calendar-days" icon:class="text-indigo-500 dark:text-indigo-400"
                            :href="route('cms.attendance.manage')" :current="request()->routeIs('cms.attendance.manage')"
                            wire:navigate>
                            {{ __('Student Attendance') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('attendance.view_history')
                        <flux:sidebar.item icon="clock" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.attendance.history')" :current="request()->routeIs('cms.attendance.history')"
                            wire:navigate>
                            {{ __('Attendance History') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('attendance.view_own')
                        <flux:sidebar.item icon="chart-bar" icon:class="text-rose-500 dark:text-rose-400"
                            :href="route('cms.attendance.participation')"
                            :current="request()->routeIs('cms.attendance.participation')" wire:navigate>
                            {{ __('My Attendance') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany
            @endif

            @if (config('modules.inventory'))
                @canany(['inventory.view', 'inventory_items.view', 'inventory_locations.view', 'inventory.reconcile', 'inventory.reports'])
                    <flux:sidebar.group :heading="__('Inventory')" class="grid" expandable :expanded="request()->routeIs('cms.inventory.*') ? 'true' : 'false'">
                    @can('inventory.view')
                        <flux:sidebar.item icon="archive-box" icon:class="text-cyan-500 dark:text-cyan-400"
                            :href="route('cms.inventory.index')" :current="request()->routeIs('cms.inventory.index')"
                            wire:navigate>
                            {{ __('Inventory Overview') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('inventory_items.view')
                        <flux:sidebar.item icon="clipboard-document-list" icon:class="text-indigo-500 dark:text-indigo-400"
                            :href="route('cms.inventory.catalogue')" :current="request()->routeIs('cms.inventory.catalogue')"
                            wire:navigate>
                            {{ __('Items & Categories') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('inventory_locations.view')
                        <flux:sidebar.item icon="building-office-2" icon:class="text-purple-500 dark:text-purple-400"
                            :href="route('cms.inventory.locations')" :current="request()->routeIs('cms.inventory.locations')"
                            wire:navigate>
                            {{ __('Locations & Rooms') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('inventory.reconcile')
                        <flux:sidebar.item icon="clipboard-document-check" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.inventory.reconcile')" :current="request()->routeIs('cms.inventory.reconcile')"
                            wire:navigate>
                            {{ __('Stock Count') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('inventory.reports')
                        <flux:sidebar.item icon="document-chart-bar" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.inventory.reports')" :current="request()->routeIs('cms.inventory.reports*')"
                            wire:navigate>
                            {{ __('Stock Reports') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany
            @endif

            @if (config('modules.payroll'))
                @canany(['payroll.view', 'payroll.manage', 'payroll.create_run', 'payroll.view_own_payslip'])
                    <flux:sidebar.group :heading="__('Payroll')" class="grid" expandable :expanded="request()->routeIs('cms.payroll.*') ? 'true' : 'false'">
                    @can('payroll.view')
                        <flux:sidebar.item icon="banknotes" icon:class="text-emerald-500 dark:text-emerald-400"
                            :href="route('cms.payroll.index')" :current="request()->routeIs('cms.payroll.index')"
                            wire:navigate>
                            {{ __('Payroll Overview') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('payroll.manage')
                        <flux:sidebar.item icon="adjustments-horizontal" icon:class="text-indigo-500 dark:text-indigo-400"
                            :href="route('cms.payroll.settings')" :current="request()->routeIs('cms.payroll.settings')"
                            wire:navigate>
                            {{ __('Categories & Rules') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="users" icon:class="text-sky-500 dark:text-sky-400"
                            :href="route('cms.payroll.staff')" :current="request()->routeIs('cms.payroll.staff')"
                            wire:navigate>
                            {{ __('Staff Pay Setup') }}
                        </flux:sidebar.item>
                    @endcan

                    @canany(['payroll.view', 'payroll.manage_loans'])
                        <flux:sidebar.item icon="credit-card" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.payroll.loans')" :current="request()->routeIs('cms.payroll.loans')"
                            wire:navigate>
                            {{ __('Staff Loans') }}
                        </flux:sidebar.item>
                    @endcanany

                    @can('payroll.view')
                        <flux:sidebar.item icon="calculator" icon:class="text-amber-500 dark:text-amber-400"
                            :href="route('cms.payroll.runs')" :current="request()->routeIs('cms.payroll.runs') || request()->routeIs('cms.payroll.bank-schedule') || request()->routeIs('cms.payroll.department-sheet')"
                            wire:navigate>
                            {{ __('Monthly Payroll') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('payroll.view_own_payslip')
                        <flux:sidebar.item icon="document-text" icon:class="text-purple-500 dark:text-purple-400"
                            :href="route('cms.payroll.my-payslips')" :current="request()->routeIs('cms.payroll.my-payslips') || request()->routeIs('cms.payroll.payslip')"
                            wire:navigate>
                            {{ __('My Payslips') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany
            @endif

            @if (config('modules.booklets'))
                @canany(['booklets.view', 'booklets.manage_templates', 'booklets.generate'])
                    <flux:sidebar.group :heading="__('Booklets')" class="grid" expandable :expanded="request()->routeIs('cms.booklets.*') ? 'true' : 'false'">
                        @can('booklets.view')
                            <flux:sidebar.item icon="book-open" icon:class="text-rose-500 dark:text-rose-400"
                                :href="route('cms.booklets.index')" :current="request()->routeIs('cms.booklets.index')"
                                wire:navigate>
                                {{ __('Generate Booklets') }}
                            </flux:sidebar.item>
                        @endcan

                        @can('booklets.manage_templates')
                            <flux:sidebar.item icon="swatch" icon:class="text-indigo-500 dark:text-indigo-400"
                                :href="route('cms.booklets.templates')" :current="request()->routeIs('cms.booklets.templates')"
                                wire:navigate>
                                {{ __('Booklet Templates') }}
                            </flux:sidebar.item>
                        @endcan

                        @can('booklets.view')
                            <flux:sidebar.item icon="clipboard-document-list" icon:class="text-teal-500 dark:text-teal-400"
                                :href="route('cms.booklets.attendance')" :current="request()->routeIs('cms.booklets.attendance')"
                                wire:navigate>
                                {{ __('Attendance Sheets') }}
                            </flux:sidebar.item>

                            <flux:sidebar.item icon="qr-code" icon:class="text-amber-500 dark:text-amber-400"
                                :href="route('cms.booklets.serials')" :current="request()->routeIs('cms.booklets.serials')"
                                wire:navigate>
                                {{ __('Serial Registry') }}
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcanany
            @endif
        </flux:sidebar.nav>

        <div class="hidden lg:block shrink-0 border-t border-zinc-200/70 pt-2 dark:border-zinc-800">
            <x-desktop-user-menu :name="auth()->user()->name" />
        </div>
    </flux:sidebar>

    <!-- Topbar & Mobile User Menu -->
    <flux:header class="border-b border-zinc-200/70 bg-white/80 backdrop-blur-sm dark:border-zinc-800 dark:bg-zinc-900/80 print:hidden">
        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

        <flux:spacer />

        <div class="flex items-center gap-2">
            <x-appearance-toggle />

            <flux:dropdown position="top" align="end" class="lg:hidden">
            <flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" />

            <flux:menu>
                <flux:menu.radio.group>
                    <div class="p-0 text-sm font-normal">
                        <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                            <flux:avatar :name="auth()->user()->name" :initials="auth()->user()->initials()" />

                            <div class="grid flex-1 text-start text-sm leading-tight">
                                <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                            </div>
                        </div>
                    </div>
                </flux:menu.radio.group>

                <flux:menu.separator />

                <flux:menu.radio.group>
                    <flux:menu.item :href="route('profile.edit')" icon="cog"
                        icon:class="text-indigo-500 dark:text-indigo-400" wire:navigate>
                        {{ __('Settings') }}
                    </flux:menu.item>
                </flux:menu.radio.group>

                <flux:menu.separator />

                <form method="POST" action="{{ route('logout') }}" class="w-full">
                    @csrf
                    <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle"
                        icon:class="text-rose-500 dark:text-rose-400" class="w-full cursor-pointer"
                        data-test="logout-button">
                        {{ __('Log out') }}
                    </flux:menu.item>
                </form>
            </flux:menu>
        </flux:dropdown>
        </div>
    </flux:header>

    {{ $slot }}

    <div class="print:hidden">
        @include('components.partials.livewire-notify-alerts')
    </div>
    @stack('scripts')
    @fluxScripts
</body>

</html>