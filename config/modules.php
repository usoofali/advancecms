<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Optional SaaS Modules
    |--------------------------------------------------------------------------
    |
    | Control which optional institutional modules are enabled and visible
    | in the sidebar, dashboards, and routes for this deployment.
    |
    | Core modules (Administration, Admissions, Academics, Courses,
    | Timetables, Online C.A, Results, and Finance) are always enabled.
    |
    */

    'placements' => filter_var(env('MODULE_PLACEMENTS', false), FILTER_VALIDATE_BOOLEAN),
    'academic_projects' => filter_var(env('MODULE_ACADEMIC_PROJECTS', false), FILTER_VALIDATE_BOOLEAN),
    'cbt_exams' => filter_var(env('MODULE_CBT_EXAMS', false), FILTER_VALIDATE_BOOLEAN),
    'attendance' => filter_var(env('MODULE_ATTENDANCE', false), FILTER_VALIDATE_BOOLEAN),
    'inventory' => filter_var(env('MODULE_INVENTORY', false), FILTER_VALIDATE_BOOLEAN),
    'payroll' => filter_var(env('MODULE_PAYROLL', false), FILTER_VALIDATE_BOOLEAN),
    'booklets' => filter_var(env('MODULE_BOOKLETS', false), FILTER_VALIDATE_BOOLEAN),

];
