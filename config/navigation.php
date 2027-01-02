<?php

return [

    /*
    |--------------------------------------------------------------------------
    | DASHBOARDS
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Dashboards',
        'icon' => 'home',
        'items' => [
            [
                'title' => 'Main Dashboard',
                'route' => 'dashboard',
                'permission' => 'dashboard.view',
                'icon' => 'home',
            ],
            [
                'title' => 'PMO Action Desk',
                'route' => 'pmo-dashboard',
                'permission' => 'pmo_dashboard.view',
                'icon' => 'clipboard',
            ],
            [
                'title' => 'Engineer Dashboard',
                'route' => 'engineer-dashboard',
                'permission' => 'engineer_dashboard.view',
                'icon' => 'user',
            ],
            [
                'title' => 'Executive Dashboard',
                'route' => 'project-progress-dashboard.index',
                'permission' => 'project_progress_dashboard.view',
                'icon' => 'chart',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | DAILY EXECUTION
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Daily Execution',
        'icon' => 'clipboard',
        'items' => [
            [
                'title' => 'DPR Entries',
                'route' => 'dprs.index',
                'permission' => 'dpr.view',
                'icon' => 'document',
            ],
            [
                'title' => 'Work Done',
                'route' => 'work-done.index',
                'permission' => 'work_done.view',
                'icon' => 'clipboard',
            ],
            [
                'title' => 'Site Photos',
                'route' => 'site-photos.index',
                'permission' => 'site_photos.view',
                'icon' => 'camera',
            ],
            [
                'title' => 'Labour Reporting',
                'route' => 'labour-reports.index',
                'permission' => 'labour_reports.view',
                'icon' => 'users',
            ],
            [
                'title' => 'Site Issues',
                'route' => 'site-issues.index',
                'permission' => 'site_issues.view',
                'icon' => 'warning',
            ],
            [
                'title' => 'Labour Attendance',
                'route' => 'labour-attendances.index',
                'permission' => 'labour_attendances.view',
                'icon' => 'calendar',
            ],
            [
                'title' => 'Weekly Attendance',
                'route' => 'weekly-attendance.index',
                'permission' => 'weekly_attendance.view',
                'icon' => 'calendar',
            ],
            [
                'title' => 'Attendance Corrections',
                'route' => 'attendance-corrections.index',
                'permission' => 'attendance_corrections.view',
                'icon' => 'history',
            ],
            [
                'title' => 'Attendance Register',
                'route' => 'labour-attendance-register.index',
                'permission' => 'attendance_register.view',
                'icon' => 'calendar',
            ],
            [
                'title' => 'Weekly Wage Sheets',
                'route' => 'weekly-wage-sheets.index',
                'permission' => 'weekly_wage_sheets.view',
                'icon' => 'currency',
            ],
            [
                'title' => 'Labour Payment Register',
                'route' => 'weekly-labour-payments.index',
                'permission' => 'weekly_labour_payments.view',
                'icon' => 'currency',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | MACHINERY & EQUIPMENT
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Machinery & Equipment',
        'icon' => 'wrench',
        'items' => [

            /*
             * Physical equipment inventory.
             *
             * This is an administrative / PMO function.
             * Engineers should not administer the company equipment register.
             */
            [
                'title' => 'Equipment Register',
                'route' => 'machinery-equipment.index',
                'permission' => 'machinery_tools.manage',
                'icon' => 'list',
            ],

            /*
             * Equipment movement between Company Yard / projects.
             *
             * This remains controlled by PMO/Admin.
             */
            [
                'title' => 'Allocations / Transfers',
                'route' => 'machinery-equipment-allocations.index',
                'permission' => 'machinery_tools.manage',
                'icon' => 'truck',
            ],

            /*
             * Operational site usage.
             *
             * Engineers can access this through
             * machinery_daily_usages.view.
             */
            [
                'title' => 'Daily Machinery Logs',
                'route' => 'machinery-daily-usages.index',
                'permission' => 'machinery_daily_usages.view',
                'icon' => 'clipboard',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | MATERIAL TRACKING
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Material Tracking',
        'icon' => 'cube',
        'items' => [
            [
                'title' => 'Material Required',
                'route' => 'material-requirements.index',
                'permission' => 'material_required.view',
                'icon' => 'document',
            ],

            [
    'title' => 'Quotations (RFQ)',
    'route' => 'rfqs.index',
    'icon' => 'document',
    'permission' => 'rfqs.view',
],
            [
                'title' => 'Quotation Comparison',
                'route' => 'rfqs.comparisons.index',
                'permission' => 'rfqs.view',
                'icon' => 'scale',
            ],
            [
                'title' => 'Quotation Awards',
                'route' => 'rfqs.awards.index',
                'permission' => 'purchase_orders.create',
                'icon' => 'clipboard',
            ],
            [
                'title' => 'Purchase Orders',
                'route' => 'purchase-orders.index',
                'permission' => 'purchase_orders.view',
                'icon' => 'clipboard',
            ],
            [
                'title' => 'Material Dispatch',
                'route' => 'material-dispatches.index',
                'permission' => 'material_dispatches.view',
                'icon' => 'truck',
            ],
            [
                'title' => 'Incoming Materials',
                'route' => 'incoming-materials.index',
                'permission' => 'incoming_materials.view',
                'icon' => 'truck',
            ],
            [
                'title' => 'Material Received',
                'route' => 'material-received.index',
                'permission' => 'material_received.view',
                'icon' => 'truck',
            ],
            [
                'title' => 'Material Consumed',
                'route' => 'material-consumed.index',
                'permission' => 'material_consumed.view',
                'icon' => 'cube',
            ],
            [
                'title' => 'Stock Register',
                'route' => 'stock-register.index',
                'permission' => 'material_ledger.view',
                'icon' => 'layers',
            ],
            [
                'title' => 'Material Ledger',
                'route' => 'material-ledger.index',
                'permission' => 'material_ledger.view',
                'icon' => 'list',
            ],
            [
                'title' => 'Shortage Report',
                'route' => 'material-shortage-report.index',
                'permission' => 'material_shortage_report.view',
                'icon' => 'warning',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | ACCOUNTS
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Accounts',
        'icon' => 'currency',
        'items' => [
            [
                'title' => 'Release to Vendors',
                'route' => 'accounts.releases.index',
                'permission' => 'accounts.approve',
                'icon' => 'truck',
            ],
            [
                'title' => 'Payments to Approve',
                'route' => 'accounts.approvals.index',
                'permission' => 'accounts.approve',
                'icon' => 'check',
            ],
            [
                'title' => 'Monthly Expenses',
                'route' => 'accounts.monthly.index',
                'permission' => 'accounts.view',
                'icon' => 'scale',
            ],
            [
                'title' => 'Bills to Pay',
                'route' => 'accounts.bills.index',
                'permission' => 'accounts.view',
                'icon' => 'document',
            ],
            [
                'title' => 'Bills Paid',
                'route' => 'accounts.bills.paid',
                'permission' => 'accounts.view',
                'icon' => 'check',
            ],
            [
                'title' => 'Payments',
                'route' => 'accounts.payments.index',
                'permission' => 'accounts.view',
                'icon' => 'currency',
            ],
            [
                'title' => 'Who We Owe',
                'route' => 'accounts.balances',
                'permission' => 'accounts.view',
                'icon' => 'scale',
            ],
            [
                'title' => 'Client Collections',
                'route' => 'accounts.collections.index',
                'permission' => 'client_collections.view',
                'icon' => 'currency',
            ],
            [
                'title' => 'Contracts',
                'route' => 'accounts.contracts.index',
                'permission' => 'contractor_jobs.view',
                'icon' => 'document',
            ],
            [
                'title' => 'Contractor Bills',
                'route' => 'accounts.contractors.index',
                'permission' => 'contractor_jobs.view',
                'icon' => 'users',
            ],
            [
                'title' => 'Project Cost',
                'route' => 'accounts.costs.index',
                'permission' => 'project_costs.view',
                'icon' => 'scale',
            ],
            [
                'title' => 'Spending Report',
                'route' => 'accounts.spending.index',
                'permission' => 'project_costs.view',
                'icon' => 'document',
            ],
            [
                'title' => 'Item Prices',
                'route' => 'accounts.prices.index',
                'permission' => 'project_costs.view',
                'icon' => 'currency',
            ],
            [
                'title' => 'My Expenses',
                'route' => 'accounts.expenses.index',
                'permission' => 'accounts.expenses',
                'icon' => 'briefcase',
            ],
            [
                'title' => 'Odoo History',
                'route' => 'accounts.odoo.index',
                'permission' => 'accounts.view',
                'icon' => 'document',
            ],
            [
                'title' => 'Paying Accounts',
                'route' => 'accounts.money-accounts.index',
                'permission' => 'accounts.manage',
                'icon' => 'building',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | ACCOUNTS MASTERS
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Accounts Masters',
        'icon' => 'currency',
        'items' => [
            [
                'title' => 'Approval Limit',
                'route' => 'accounts.approval-limit.edit',
                'permission' => 'accounts.approve',
                'icon' => 'check',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | HR
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'HR',
        'icon' => 'users',
        'items' => [
            [
                'title' => 'Employees',
                'route' => 'hr.employees.index',
                'permission' => 'employees.view',
                'icon' => 'users',
            ],
            [
                'title' => 'Employee Attendance',
                'route' => 'hr.attendance.index',
                'permission' => 'employees.view',
                'icon' => 'calendar',
            ],
            [
                'title' => 'Salary Rules',
                'route' => 'hr.rules.edit',
                'permission' => 'employees.manage',
                'icon' => 'settings',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | PLANNING
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Planning',
        'icon' => 'calendar',
        'items' => [
            [
                'title' => 'Tomorrow Plan',
                'route' => 'tomorrow-plans.index',
                'permission' => 'tomorrow_plans.view',
                'icon' => 'calendar',
            ],
            [
                'title' => 'Weekly Plan',
                'route' => 'weekly-plans.index',
                'permission' => 'weekly_plans.view',
                'icon' => 'calendar',
            ],
            [
                'title' => 'Weekly Progress',
                'route' => 'weekly-plans.progress-dashboard',
                'permission' => 'weekly_plans.view',
                'icon' => 'chart',
            ],
            [
                'title' => 'Monthly Plan',
                'route' => 'monthly-plans.index',
                'permission' => 'monthly_plans.view',
                'icon' => 'calendar',
            ],
            [
                'title' => 'Monthly Progress',
                'route' => 'monthly-plans.progress-dashboard',
                'permission' => 'monthly_plans.view',
                'icon' => 'chart',
            ],
            [
                'title' => 'Plan vs Actual',
                'route' => 'plan-vs-actual.index',
                'permission' => 'plan_vs_actual.view',
                'icon' => 'chart',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | PROJECT SETUP
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Project Setup',
        'icon' => 'building',
        'items' => [
            [
                'title' => 'Projects',
                'route' => 'projects.index',
                'permission' => 'projects.view',
                'icon' => 'building',
            ],
            [
                'title' => 'Project Structure',
                'route' => 'project-locations.index',
                'permission' => 'location_masters.view',
                'icon' => 'tree',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | EXECUTION MASTERS
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Execution Masters',
        'icon' => 'settings',
        'items' => [
            [
                'title' => 'Activity Divisions',
                'route' => 'activity-divisions.index',
                'permission' => 'activities.view',
                'icon' => 'grid',
            ],
            [
                'title' => 'Work Stages',
                'route' => 'work-stages.index',
                'permission' => 'activities.view',
                'icon' => 'list',
            ],
            [
                'title' => 'Activities',
                'route' => 'activities.index',
                'permission' => 'activities.view',
                'icon' => 'clipboard',
            ],
            [
                'title' => 'Activity Mapping',
                'route' => 'activity-mappings.index',
                'permission' => 'activity_mappings.view',
                'icon' => 'link',
            ],
            [
                'title' => 'Work Packages',
                'route' => 'construction-work-packages.index',
                'permission' => 'construction_work_packages.view',
                'icon' => 'layers',
            ],
            [
                'title' => 'Machinery / Equipment Master',
                'route' => 'machinery-tools.index',
                'permission' => 'machinery_tools.view',
                'icon' => 'wrench',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | MATERIAL MASTERS
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Material Masters',
        'icon' => 'cube',
        'items' => [
            [
                'title' => 'Material Categories',
                'route' => 'material-categories.index',
                'permission' => 'material_categories.view',
                'icon' => 'folder',
            ],
            [
                'title' => 'Materials',
                'route' => 'materials.index',
                'permission' => 'materials.view',
                'icon' => 'cube',
            ],
            [
                'title' => 'Unit Masters',
                'route' => 'unit-masters.index',
                'permission' => 'materials.view',
                'icon' => 'scale',
            ],
            [
                'title' => 'Vendors',
                'route' => 'vendors.index',
                'permission' => 'vendors.view',
                'icon' => 'truck',
            ],
            [
                'title' => 'Product Master',
                'route' => 'material-types.index',
                'permission' => 'material_types.view',
            ],
            [
                'title' => 'Product Approvals',
                'route' => 'product-reviews.index',
                'permission' => 'material_types.approve',
                'icon' => 'review',
            ],
            [
                'title' => 'Material Brands',
                'route' => 'brand-masters.index',
                'permission' => 'brand_masters.view',
            ],
            [
                'title' => 'Material Specifications',
                'route' => 'material-specifications.index',
                'permission' => 'material_specifications.view',
            ],
            [
                'title' => 'Material Grades / Ratings',
                'route' => 'material-grades.index',
                'permission' => 'material_grades.view',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | LOCATION MASTERS
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Location Masters',
        'icon' => 'map',
        'items' => [
            [
                'title' => 'Block Masters',
                'route' => 'location-block-masters.index',
                'permission' => 'location_masters.view',
                'icon' => 'building',
            ],
            [
                'title' => 'Floor Masters',
                'route' => 'location-floor-masters.index',
                'permission' => 'location_masters.view',
                'icon' => 'layers',
            ],
            [
                'title' => 'Unit Masters',
                'route' => 'location-unit-masters.index',
                'permission' => 'location_masters.view',
                'icon' => 'home',
            ],
            [
                'title' => 'Room Masters',
                'route' => 'location-room-masters.index',
                'permission' => 'location_masters.view',
                'icon' => 'door',
            ],
            [
                'title' => 'Subspace Masters',
                'route' => 'location-subspace-masters.index',
                'permission' => 'location_masters.view',
                'icon' => 'square',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | LABOUR & CONTRACTORS
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Labour & Contractors',
        'icon' => 'users',
        'items' => [

            [
                'title' => 'Labour Master',
                'route' => 'labours.index',
                'permission' => 'labour_masters.view',
                'icon' => 'users',
            ],

            [
                'title' => 'Labour Types',
                'route' => 'labour-types.index',
                'permission' => 'labour_types.view',
                'icon' => 'users',
            ],

            [
                'title' => 'Attendance Statuses',
                'route' => 'attendance-statuses.index',
                'permission' => 'labour_master_data.view',
                'icon' => 'list',
            ],

            [
                'title' => 'Genders',
                'route' => 'genders.index',
                'permission' => 'labour_master_data.view',
                'icon' => 'users',
            ],

            [
                'title' => 'Manpower Sources',
                'route' => 'manpower-sources.index',
                'permission' => 'labour_master_data.view',
                'icon' => 'briefcase',
            ],

            [
                'title' => 'Skill Categories',
                'route' => 'skill-categories.index',
                'permission' => 'labour_master_data.view',
                'icon' => 'list',
            ],

            [
                'title' => 'Designation Roles',
                'route' => 'designation-roles.index',
                'permission' => 'labour_master_data.view',
                'icon' => 'list',
            ],

            [
                'title' => 'Working Statuses',
                'route' => 'working-statuses.index',
                'permission' => 'labour_master_data.view',
                'icon' => 'list',
            ],

            [
                'title' => 'Shifts',
                'route' => 'shifts.index',
                'permission' => 'labour_master_data.view',
                'icon' => 'clock',
            ],

            [
                'title' => 'Contractors',
                'route' => 'contractors.index',
                'permission' => 'contractors.view',
                'icon' => 'briefcase',
            ],

            [
                'title' => 'Service Categories',
                'route' => 'contractor-service-categories.index',
                'permission' => 'contractors.view',
                'icon' => 'list',
            ],

        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | REPORTS
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Reports',
        'icon' => 'chart',
        'items' => [
            [
                'title' => 'Labour Wage Reports',
                'route' => 'reports.labour-wages.index',
                'permission' => 'reports.labour',
                'icon' => 'currency',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | CLIENT CONTROL
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Client Control',
        'icon' => 'shield',
        'items' => [
            [
                'title' => 'Client Accounts & Grants',
                'route' => 'client-control.admin.index',
                'permission' => 'client_control.view',
                'icon' => 'users',
            ],
            [
                'title' => 'Project Work Progress',
                'route' => 'client-control.admin.progress.index',
                'permission' => 'client_control.view',
                'icon' => 'chart',
            ],
            [
                'title' => 'Common Stages & Tasks',
                'route' => 'client-control.admin.progress.master.index',
                'permission' => 'client_control.progress.manage',
                'icon' => 'layers',
            ],
            [
                'title' => 'Weekly Progress Reports',
                'route' => 'client-control.admin.reports.index',
                'permission' => 'client_control.view',
                'icon' => 'document',
            ],
            // CLIENT CONTROL — DOCUMENT VAULT
            [
                'title' => 'Document Vault',
                'route' => 'client-control.admin.vault.index',
                'permission' => 'client_control.documents.view',
                'icon' => 'folder',
            ],
            [
                'title' => 'Project QA/QC Register',
                'route' => 'client-control.admin.quality.register.index',
                'permission' => 'client_control.quality.view',
                'icon' => 'clipboard',
            ],
            // CLIENT CONTROL — QA/QC QUALITY & TESTING (PHASE 1)
            [
                'title' => 'Quality & Testing',
                'route' => 'client-control.admin.quality.tests.index',
                'permission' => 'client_control.quality.view',
                'icon' => 'clipboard',
            ],
            // CLIENT CONTROL — MY DECISIONS
            [
                'title' => 'My Decisions',
                'route' => 'client-control.admin.decisions.index',
                'permission' => 'client_control.decisions.view',
                'icon' => 'clipboard',
            ],
            // CLIENT CONTROL — PAYMENTS & MILESTONES
            [
                'title' => 'Payments & Milestones',
                'route' => 'client-control.admin.payments.index',
                'permission' => 'client_control.payments.view',
                'icon' => 'currency',
            ],
            [
                'title' => 'Construction Drawings',
                'route' => 'client-control.admin.drawings.index',
                'permission' => 'client_control.drawings.view',
                'icon' => 'document',
            ],
            [
                'title' => 'Drawing Masters',
                'route' => 'client-control.admin.drawings.masters.index',
                'permission' => 'client_control.drawings.manage_masters',
                'icon' => 'layers',
            ],
            [
                'title' => 'Support Desk',
                'route' => 'client-control.admin.support.tickets.index',
                'permission' => 'client_control.support.view',
                'icon' => 'clipboard',
            ],
            [
                'title' => 'Project Contacts',
                'route' => 'client-control.admin.support.contacts.index',
                'permission' => 'client_control.support.manage_contacts',
                'icon' => 'clipboard',
            ],
            [
                'title' => 'Client Publications',
                'route' => 'client-control.admin.publications.index',
                'permission' => 'client_control.view',
                'icon' => 'folder',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | ADMINISTRATION
    |--------------------------------------------------------------------------
    */

    [
        'title' => 'Administration',
        'icon' => 'cog',
        'items' => [

            [
                'title' => 'Users',
                'route' => 'users.index',
                'permission' => 'users.view',
                'icon' => 'user',
            ],

            [
                'title' => 'Departments',
                'route' => 'departments.index',
                'permission' => 'departments.view',
                'icon' => 'building',
            ],

            [
                'title' => 'Employee Designations',
                'route' => 'employee-designations.index',
                'permission' => 'employee_designations.view',
                'icon' => 'briefcase',
            ],

            [
                'title' => 'Roles',
                'route' => 'roles.index',
                'permission' => 'roles.view',
                'icon' => 'key',
            ],

            [
                'title' => 'Permissions',
                'route' => 'permissions.index',
                'permission' => 'permissions.view',
                'icon' => 'lock',
            ],

            [
                'title' => 'Role Permissions',
                'route' => 'role-permissions.index',
                'permission' => 'role_permissions.view',
                'icon' => 'shield',
            ],

            [
                'title' => 'Audit Trail',
                'route' => 'audit-logs.index',
                'permission' => 'audit_trail.view',
                'icon' => 'history',
            ],

        ],
    ],

];