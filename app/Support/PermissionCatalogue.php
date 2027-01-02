<?php

namespace App\Support;

use App\Models\Permission;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Arranges permissions for the Role Permissions page: areas in menu order, one row per
 * module, one readable label per action. A permission missing from AREAS still shows,
 * under "Other".
 */
class PermissionCatalogue
{
    /** Permission prefix => row title, grouped the way the menu is. */
    private const AREAS = [
        'Dashboards' => [
            'dashboard' => 'Main Dashboard',
            'pmo_dashboard' => 'PMO Action Desk',
            'engineer_dashboard' => 'Engineer Dashboard',
            'ceo_dashboard' => 'CEO Dashboard',
            'accountant_dashboard' => 'Accountant Dashboard',
            'project_dashboard' => 'Project Dashboard',
            'project_progress_dashboard' => 'Executive Dashboard',
            'project_health_dashboard' => 'Project Health Dashboard',
            'pmo_exception_dashboard' => 'PMO Exception Dashboard',
        ],
        'Daily Execution' => [
            'dpr' => 'DPR Entries',
            'dpr_reviews' => 'DPR Review',
            'work_done' => 'Work Done',
            'site_photos' => 'Site Photos',
            'site_issues' => 'Site Issues',
            'machinery_daily_usages' => 'Daily Machinery Logs',
        ],
        'Attendance & Wages' => [
            'labour_attendances' => 'Labour Attendance',
            'weekly_attendance' => 'Weekly Attendance',
            'attendance_corrections' => 'Attendance Corrections',
            'attendance_register' => 'Attendance Register',
            'labour_reports' => 'Labour Reporting',
            'weekly_wage_sheets' => 'Weekly Wage Sheets',
            'weekly_labour_payments' => 'Labour Payment Register',
        ],
        'Material Tracking' => [
            'material_required' => 'Material Required',
            'rfqs' => 'Quotations (RFQ)',
            'purchase_orders' => 'Purchase Orders',
            'material_dispatches' => 'Material Dispatch',
            'incoming_materials' => 'Incoming Materials',
            'material_received' => 'Material Received',
            'material_verification' => 'Material Verification',
            'material_consumed' => 'Material Consumed',
            'material_ledger' => 'Stock Register & Ledger',
            'material_shortage_report' => 'Shortage Report',
        ],
        'Accounts' => [
            'accounts' => 'Bills & Payments',
            'client_collections' => 'Client Collections',
            'contractor_jobs' => 'Contracts & Contractor Bills',
            'contract_extras' => 'Extra Work on Contracts',
            'project_costs' => 'Project Cost, Spending & Item Prices',
        ],
        'HR' => [
            'employees' => 'Employees, Attendance & Salaries',
        ],
        'Planning & Reports' => [
            'tomorrow_plans' => 'Tomorrow Plan',
            'weekly_plans' => 'Weekly Plan',
            'monthly_plans' => 'Monthly Plan',
            'plan_vs_actual' => 'Plan vs Actual',
            'activity_progress' => 'Activity Progress',
            'reports' => 'Reports',
        ],
        'Project & Execution Setup' => [
            'projects' => 'Projects',
            'location_masters' => 'Project Structure & Locations',
            'activities' => 'Activities & Work Stages',
            'activity_mappings' => 'Activity Mapping',
            'mapping_queue' => 'Mapping Queue & Catalogue Mapping',
            'construction_work_packages' => 'Work Packages',
            'machinery_tools' => 'Machinery & Equipment',
        ],
        'Material Masters' => [
            'materials' => 'Materials & Units',
            'material_categories' => 'Material Categories',
            'material_types' => 'Product Master',
            'brand_masters' => 'Material Brands',
            'material_specifications' => 'Material Specifications',
            'material_grades' => 'Material Grades / Ratings',
            'vendors' => 'Vendors',
        ],
        'Labour & Contractors' => [
            'labour_masters' => 'Labour Master & Groups',
            'labour_types' => 'Labour Types',
            'labour_master_data' => 'Labour Master Data',
            'contractors' => 'Contractors',
        ],
        'Client Control' => [
            'client_control' => 'Client Control',
        ],
        'Administration' => [
            'users' => 'Users',
            'roles' => 'Roles',
            'permissions' => 'Permissions',
            'role_permissions' => 'Role Permissions',
            'departments' => 'Departments',
            'employee_designations' => 'Employee Designations',
            'audit_trail' => 'Audit Trail',
        ],
        'Other' => [],
        self::UNUSED => [
            'boq' => 'BOQ',
            'client_billing' => 'Client Billing',
            'contractor_performance' => 'Contractor Performance',
            'cost_dashboard' => 'Cost Dashboard',
            'documents' => 'Documents',
            'material_balance_dashboard' => 'Material Balance Dashboard',
            'pending_material_classifications' => 'Pending Master Review',
            'product_usage_mappings' => 'Product Usage Mapping',
            'productivity_dashboard' => 'Productivity Dashboard',
            'purchase_requisitions' => 'Purchase Requisitions',
            'quality_checklists' => 'Quality Checklists',
            'safety_observations' => 'Safety Observations',
            'system_settings' => 'System Settings',
            'vendor_billing' => 'Vendor Billing',
            'work_orders' => 'Work Orders',
        ],
    ];

    /** Permissions that no page checks yet. */
    public const UNUSED = 'Not used yet';

    private const ACTION_LABELS = [
        'toggle_status' => 'Activate / Deactivate',
        'mark_paid' => 'Mark paid',
        'pmo_exception' => 'PMO exceptions',
        'dpr' => 'DPR',
        'report_pm_verify' => 'Report PM verify',
        'accountant_verify' => 'Verify bills',
        'expenses' => 'Own expenses',
        'complete' => 'Mark stages complete',
        'receive' => 'Record money received',
    ];

    private const ACTION_ORDER = [
        'view', 'create', 'edit', 'update', 'delete', 'submit', 'verify', 'approve', 'reject', 'manage',
    ];

    /**
     * @param  Collection<int, Permission>  $permissions
     * @return array<string, array<string, list<array{id: int, name: string, label: string, hint: string}>>>
     */
    public static function arrange(Collection $permissions): array
    {
        $areas = array_map(fn (): array => [], self::AREAS);

        foreach ($permissions as $permission) {
            [$area, $title, $action] = self::place($permission->name);

            $areas[$area][$title][] = [
                'id' => $permission->id,
                'name' => $permission->name,
                'label' => self::ACTION_LABELS[$action] ?? Str::ucfirst(str_replace(['_', '.'], ' ', $action)),
                'hint' => $permission->description ?: $permission->name,
                'order' => array_search($action, self::ACTION_ORDER, true),
            ];
        }

        foreach ($areas as $area => $rows) {
            $titles = array_values(self::AREAS[$area]);

            uksort($rows, fn (string $a, string $b): int => [self::rank($a, $titles), $a] <=> [self::rank($b, $titles), $b]);

            $areas[$area] = array_map(function (array $actions): array {
                usort($actions, fn (array $a, array $b): int => [$a['order'] === false ? 50 : $a['order'], $a['label']]
                    <=> [$b['order'] === false ? 50 : $b['order'], $b['label']]);

                return $actions;
            }, $rows);
        }

        return array_filter($areas);
    }

    /** @return array{string, string, string} area, row title, action */
    private static function place(string $name): array
    {
        [$prefix, $action] = array_pad(explode('.', $name, 2), 2, 'view');

        // client_control.payments.view belongs to a "Payments" row, not one row of 60 actions.
        if ($prefix === 'client_control' && str_contains($action, '.')) {
            [$section, $action] = explode('.', $action, 2);

            return ['Client Control', Str::headline($section), $action];
        }

        foreach (self::AREAS as $area => $modules) {
            if (isset($modules[$prefix])) {
                return [$area, $modules[$prefix], $action];
            }
        }

        return ['Other', Str::headline($prefix), $action];
    }

    /** @param list<string> $titles */
    private static function rank(string $title, array $titles): int
    {
        $rank = array_search($title, $titles, true);

        return $rank === false ? 999 : $rank;
    }
}
