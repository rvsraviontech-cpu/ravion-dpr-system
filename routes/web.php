<?php

use App\Http\Controllers\Accounts\ApprovalLimitController;
use App\Http\Controllers\Accounts\ContractorAttendanceController;
use App\Http\Controllers\Accounts\ContractorController as AccountContractorController;
use App\Http\Controllers\Accounts\ContractorJobController;
use App\Http\Controllers\Accounts\ContractTypeController;
use App\Http\Controllers\Accounts\VendorReleaseController;
use App\Http\Controllers\Accounts\ItemPriceController;
use App\Http\Controllers\Accounts\ProjectCostController;
use App\Http\Controllers\Accounts\SpendingReportController;
use App\Http\Controllers\Accounts\ApprovalController as AccountApprovalController;
use App\Http\Controllers\Accounts\BillController as AccountBillController;
use App\Http\Controllers\Accounts\ExpenseController as AccountExpenseController;
use App\Http\Controllers\Accounts\FileController as AccountFileController;
use App\Http\Controllers\Accounts\MoneyAccountController;
use App\Http\Controllers\Accounts\MonthlyExpenseController;
use App\Http\Controllers\Accounts\OdooHistoryController;
use App\Http\Controllers\Accounts\ClientCollectionController;
use App\Http\Controllers\Accounts\ClientReceiptController;
use App\Http\Controllers\Accounts\PaymentController as AccountPaymentController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ContractorController;
use App\Http\Controllers\DprController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\LabourTypeController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\MachineryToolController;
use App\Http\Controllers\WeeklyPlanController;
use App\Http\Controllers\ActivityMappingController;
use App\Http\Controllers\ProjectLocationController;
use App\Http\Controllers\ProjectStructureMasterController;
use App\Http\Controllers\LocationBlockMasterController;
use App\Http\Controllers\LocationFloorMasterController;
use App\Http\Controllers\LocationUnitMasterController;
use App\Http\Controllers\LocationRoomMasterController;
use App\Http\Controllers\LocationSubspaceMasterController;
use App\Http\Controllers\LocationMasterController;
use App\Http\Controllers\LabourReportController;
use App\Http\Controllers\MaterialReceivedController;
use App\Http\Controllers\MaterialCategoryController;
use App\Http\Controllers\MaterialConsumedController;
use App\Http\Controllers\StockRegisterController;
use App\Http\Controllers\MaterialLedgerController;
use App\Http\Controllers\MaterialRequirementController;
use App\Http\Controllers\MaterialShortageReportController;
use App\Http\Controllers\TomorrowPlanController;
use App\Http\Controllers\SiteIssueController;
use App\Http\Controllers\SitePhotoController;
use App\Http\Controllers\PlanVsActualController;
use App\Http\Controllers\MonthlyPlanController;
use App\Http\Controllers\MaterialVerificationController;
use App\Http\Controllers\MappingPendingQueueController;
use App\Http\Controllers\ProjectProgressDashboardController;
use App\Http\Controllers\ProjectDashboardController;
use App\Http\Controllers\ActivityProgressController;
use App\Http\Controllers\ProjectHealthDashboardController;
use App\Http\Controllers\PmoExceptionDashboardController;
use App\Http\Controllers\PmoDashboardController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\LabourCategoryController;
use App\Http\Controllers\UnitMasterController;
use App\Http\Controllers\BrandMasterController;
use App\Http\Controllers\BrandSegmentController;
use App\Http\Controllers\ActivityDivisionController;
use App\Http\Controllers\WorkStageController;
use App\Http\Controllers\ContractorServiceCategoryController;
use App\Http\Controllers\AttendanceStatusController;
use App\Http\Controllers\GenderController;
use App\Http\Controllers\ManpowerSourceController;
use App\Http\Controllers\SkillCategoryController;
use App\Http\Controllers\DesignationRoleController;
use App\Http\Controllers\WorkingStatusController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\LabourController;
use App\Http\Controllers\LabourAttendanceController;
use App\Http\Controllers\LabourAttendanceCorrectionController;
use App\Http\Controllers\AttendanceCorrectionController;
use App\Http\Controllers\LabourAttendanceRegisterController;
use App\Http\Controllers\WeeklyWageSheetController;
use App\Http\Controllers\WeeklyLabourPaymentController;
use App\Http\Controllers\MaterialSpecificationController;
use App\Http\Controllers\MaterialTypeController;
use App\Http\Controllers\MaterialGradeController;
use App\Http\Controllers\DprWorkItemController;
use App\Http\Controllers\WorkDoneController;
use App\Http\Controllers\WorkActivitySearchController;
use App\Http\Controllers\LabourGroupController;
use App\Http\Controllers\WeeklyAttendanceController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeDesignationController;
use App\Http\Controllers\Reports\LabourWageReportController;
use App\Http\Controllers\ConstructionWorkPackageController;
use App\Http\Controllers\ConstructionWorkPackageMaterialController;
use App\Http\Controllers\MaterialCatalogMappingController;
use App\Http\Controllers\Materials\ProductSearchController;
use App\Http\Controllers\Materials\ProductQuickAddController;
use App\Http\Controllers\ProductReviewController;
use App\Services\ProductCatalogueService;
use App\Http\Controllers\Materials\ProductDependencyController;
use App\Http\Controllers\Materials\MaterialBibleCatalogueController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\MaterialDispatchController;
use App\Http\Controllers\MaterialDispatchReceiptController;
use App\Http\Controllers\ProjectRoomDesignerController;
use App\Http\Controllers\IntelligentRoomSetupController;
use App\Http\Controllers\MachineryEquipmentController;
use App\Http\Controllers\MachineryEquipmentAllocationController;
use App\Http\Controllers\MachineryDailyUsageController;
use App\Http\Controllers\MaterialVariantController;
use App\Http\Controllers\WorkDoneReviewController;
use App\Http\Controllers\Hr\EmployeeAttendanceController;
use App\Http\Controllers\Hr\EmployeeController;
use App\Http\Controllers\Hr\SalaryController;
use App\Http\Controllers\Hr\SalaryRuleController;






/*
|==========================================================================
| PUBLIC — WELCOME AND DASHBOARD
|==========================================================================
*/
Route::get('/', [\App\Http\Controllers\MobileAppController::class, 'launch']);

/*
|--------------------------------------------------------------------------
| Installed phone app (PWA)
|--------------------------------------------------------------------------
*/
Route::get('/app', [\App\Http\Controllers\MobileAppController::class, 'launch'])
    ->name('mobile-app.launch');

Route::get('/app/session', [\App\Http\Controllers\MobileAppController::class, 'session'])
    ->name('mobile-app.session');

Route::post('/app/restore-draft', [\App\Http\Controllers\MobileAppController::class, 'restoreDraft'])
    ->middleware('auth')
    ->name('mobile-app.restore-draft');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified', 'permission:dashboard.view'])->name('dashboard');

/*
|--------------------------------------------------------------------------
| Public vendor RFQ portal — token access, no ERP login
|--------------------------------------------------------------------------
| Keep web middleware (sessions + CSRF). Controller must validate token,
| expiration, revocation and invitation scope on every request.
*/
Route::get('/vendor/rfq/{token}', [\App\Http\Controllers\RfqVendorAccessController::class, 'show'])
    ->where('token', '[a-f0-9]{64}')
    ->middleware('throttle:30,1')
    ->name('vendor-rfqs.show');

Route::post('/vendor/rfq/{token}', [\App\Http\Controllers\RfqVendorAccessController::class, 'save'])
    ->where('token', '[a-f0-9]{64}')
    ->middleware('throttle:15,1')
    ->name('vendor-rfqs.save');

/* Internal ERP routes — login required */
/*
|==========================================================================
| ERP — AUTHENTICATED INTERNAL ROUTES
|==========================================================================
*/
Route::middleware('auth')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Profile
    |--------------------------------------------------------------------------
    */

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

    /*
    |--------------------------------------------------------------------------
    | Purchase Orders, Dispatches and Incoming Materials
    |--------------------------------------------------------------------------
    | Same permissions as the menu (config/navigation.php) for viewing, plus one
    | per action. Keep the custom routes BEFORE Route::resource().
    */

    Route::get('/purchase-orders/approved-requirement-items', [PurchaseOrderController::class, 'approvedRequirementItems'])
        ->name('purchase-orders.approved-requirement-items')
        ->middleware('permission:purchase_orders.create');

    Route::post('/purchase-orders/{purchaseOrder}/place-order', [PurchaseOrderController::class, 'placeOrder'])
        ->name('purchase-orders.place-order')
        ->middleware('permission:purchase_orders.place_order');

    Route::get('/purchase-orders/{purchaseOrder}/pdf', [PurchaseOrderController::class, 'exportPdf'])
        ->name('purchase-orders.pdf')
        ->middleware('permission:purchase_orders.view');

    Route::resource('purchase-orders', PurchaseOrderController::class)
        ->middlewareFor(['index', 'show'], 'permission:purchase_orders.view')
        ->middlewareFor(['create', 'store'], 'permission:purchase_orders.create')
        ->middlewareFor(['edit', 'update'], 'permission:purchase_orders.edit|accounts.manage')
        ->middlewareFor('destroy', 'permission:purchase_orders.edit');

    // Used by both the create and the edit form, so either permission is enough.
    Route::get('/material-dispatches/approved-requirement-items', [MaterialDispatchController::class, 'approvedRequirementItems'])
        ->name('material-dispatches.approved-requirement-items')
        ->middleware('permission:material_dispatches.create|material_dispatches.edit');

    Route::get('/material-dispatches/site-stock/{project}', [MaterialDispatchController::class, 'siteStock'])
        ->name('material-dispatches.site-stock')
        ->middleware('permission:material_dispatches.create|material_dispatches.edit');

    Route::patch('/material-dispatches/{materialDispatch}/dispatch', [MaterialDispatchController::class, 'dispatch'])
        ->name('material-dispatches.dispatch')
        ->middleware('permission:material_dispatches.dispatch');

    Route::patch('/material-dispatches/{materialDispatch}/recall', [MaterialDispatchController::class, 'recall'])
        ->name('material-dispatches.recall')
        ->middleware('permission:material_dispatches.dispatch');

    Route::resource('material-dispatches', MaterialDispatchController::class)
        ->parameters(['material-dispatches' => 'materialDispatch'])
        ->middlewareFor(['index', 'show'], 'permission:material_dispatches.view')
        ->middlewareFor(['create', 'store'], 'permission:material_dispatches.create')
        ->middlewareFor(['edit', 'update', 'destroy'], 'permission:material_dispatches.edit');

    Route::get('/incoming-materials', [MaterialDispatchReceiptController::class, 'index'])
        ->name('incoming-materials.index')
        ->middleware('permission:incoming_materials.view');

    // Dispatches are received on the Material Received form now; old links still work.
    Route::get('/incoming-materials/{materialDispatch}/receive', [MaterialDispatchReceiptController::class, 'receive'])
        ->name('incoming-materials.receive')
        ->middleware('permission:incoming_materials.receive|material_received.create');

    Route::get('/dispatch-receipts/{materialDispatchReceipt}', [MaterialDispatchReceiptController::class, 'show'])
        ->name('dispatch-receipts.show')
        ->middleware('permission:incoming_materials.view');


        Route::get('/ajax/projects/{project}/blocks', [ProjectLocationController::class, 'ajaxBlocks'])->name('ajax.project.blocks');
Route::get('/ajax/blocks/{block}/floors', [ProjectLocationController::class, 'ajaxFloors'])->name('ajax.block.floors');
Route::get('/ajax/floors/{floor}/units', [ProjectLocationController::class, 'ajaxUnits'])->name('ajax.floor.units');
Route::get('/ajax/units/{unit}/rooms', [ProjectLocationController::class, 'ajaxRooms'])->name('ajax.unit.rooms');
Route::get('/ajax/rooms/{room}/subspaces', [ProjectLocationController::class, 'ajaxSubspaces'])->name('ajax.room.subspaces');
Route::resource('activity-divisions', ActivityDivisionController::class)
    ->middleware('permission:activities.manage');

Route::resource('work-stages', WorkStageController::class)
    ->middleware('permission:activities.manage');


    Route::get(
    '/reports/labour-wages',
    [LabourWageReportController::class, 'index']
)
    ->name('reports.labour-wages.index')
    ->middleware('permission:reports.labour');

Route::get(
    '/reports/labour-wages/pdf',
    [LabourWageReportController::class, 'pdf']
)
    ->name('reports.labour-wages.pdf')
    ->middleware('permission:reports.labour');

    // Intelligent Room Setup — preview and additive generation only.
    Route::get('/project-locations/rooms/{projectRoom}/quick-setup', [IntelligentRoomSetupController::class, 'show'])
        ->name('project-locations.rooms.quick-setup')->middleware('permission:location_masters.manage');
    Route::post('/project-locations/rooms/{projectRoom}/quick-setup/preview', [IntelligentRoomSetupController::class, 'preview'])
        ->name('project-locations.rooms.quick-setup.preview')->middleware('permission:location_masters.manage');
    Route::post('/project-locations/rooms/{projectRoom}/quick-setup/generate', [IntelligentRoomSetupController::class, 'generate'])
        ->name('project-locations.rooms.quick-setup.generate')->middleware('permission:location_masters.manage');

    Route::get('/project-locations/rooms/{projectRoom}/designer', [ProjectRoomDesignerController::class, 'show'])->name('project-locations.rooms.designer');
Route::put('/project-locations/rooms/{projectRoom}/designer/geometry', [ProjectRoomDesignerController::class, 'saveGeometry'])->name('project-locations.rooms.designer.geometry');
Route::post('/project-locations/rooms/{projectRoom}/designer/walls', [ProjectRoomDesignerController::class, 'saveWall'])->name('project-locations.rooms.designer.wall');


Route::post('/project-locations/rooms/{projectRoom}/designer/openings', [ProjectRoomDesignerController::class, 'saveOpening'])->name('project-locations.rooms.designer.opening');
 Route::post('/project-locations/rooms/{projectRoom}/designer/zones', [ProjectRoomDesignerController::class, 'saveZone'])->name('project-locations.rooms.designer.zone');
     /* ROUTE SECTION: CLIENT CONTROL — ERP ADMIN WORK PROGRESS */
Route::prefix('client-control/progress')
    ->name('client-control.admin.progress.')
    ->controller(\App\Http\Controllers\ClientControl\ClientWorkProgressController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{project}', 'show')
    ->whereNumber('project')
    ->name('show');

        Route::post('/{project}/stages', 'storeStage')
            ->name('stages.store');

        Route::post('/{project}/stages/{stage}/tasks', 'storeTask')
            ->name('tasks.store');

        Route::patch(
            '/{project}/stages/{stage}/tasks/{task}/progress',
            'updateTaskProgress'
        )->name('tasks.progress');

        Route::patch(
    '/{project}/stages/{stage}',
    [\App\Http\Controllers\ClientControl\ClientWorkProgressController::class, 'updateStage']
)->middleware('permission:client_control.progress.manage')
 ->name('stages.update');

Route::post(
    '/{project}/stages/{stage}/archive',
    [\App\Http\Controllers\ClientControl\ClientWorkProgressController::class, 'archiveStage']
)->middleware('permission:client_control.progress.manage')
 ->name('stages.archive');

Route::post(
    '/{project}/stages/{stage}/restore',
    [\App\Http\Controllers\ClientControl\ClientWorkProgressController::class, 'restoreStage']
)->middleware('permission:client_control.progress.manage')
 ->name('stages.restore');
    });

    $progressSnapshots = \App\Http\Controllers\ClientControl\ClientProgressSnapshotController::class;
Route::prefix('client-control/progress/{project}/snapshots')->whereNumber('project')->name('client-control.admin.progress.snapshots.')->group(function () use ($progressSnapshots) {
    Route::get('/', [$progressSnapshots, 'index'])->middleware('permission:client_control.progress.view')->name('index');
    Route::post('/', [$progressSnapshots, 'create'])->middleware('permission:client_control.progress.update')->name('create');
    Route::post('/{snapshot}/submit', [$progressSnapshots, 'submit'])->middleware('permission:client_control.progress.update')->whereNumber('snapshot')->name('submit');
    Route::post('/{snapshot}/approve', [$progressSnapshots, 'approve'])->middleware('permission:client_control.progress.review')->whereNumber('snapshot')->name('approve');
    Route::post('/{snapshot}/publish', [$progressSnapshots, 'publish'])->middleware('permission:client_control.publish')->whereNumber('snapshot')->name('publish');
});

    Route::prefix('client-control/progress/master')
    ->name('client-control.admin.progress.master.')
    ->controller(\App\Http\Controllers\ClientControl\ClientCommonProgressController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/stages', 'storeStage')->name('stages.store');
        Route::patch('/stages/{stage}', 'updateStage')->name('stages.update');
        Route::patch('/stages/{stage}/archive', 'archiveStage')->name('stages.archive');
        Route::post('/stages/{stage}/tasks', 'storeTask')->name('tasks.store');
        Route::patch('/stages/{stage}/tasks/{task}', 'updateTask')->name('tasks.update');
        Route::patch('/stages/{stage}/tasks/{task}/archive', 'archiveTask')->name('tasks.archive');
    });

Route::get('client-control/progress/{project}/common-preview',
    [\App\Http\Controllers\ClientControl\ClientCommonProgressController::class, 'preview'])
    ->whereNumber('project')->name('client-control.admin.progress.master.preview');
Route::post('client-control/progress/{project}/common-import',
    [\App\Http\Controllers\ClientControl\ClientCommonProgressController::class, 'import'])
    ->whereNumber('project')->name('client-control.admin.progress.master.import');


    Route::prefix('client-control/decisions')->name('client-control.admin.decisions.')->group(function () {
    $c = \App\Http\Controllers\ClientControl\ClientDecisionAdminController::class;
    Route::get('/', [$c, 'index'])->middleware('permission:client_control.decisions.view')->name('index');
    Route::get('/create', [$c, 'create'])->middleware('permission:client_control.decisions.create')->name('create');
    Route::post('/', [$c, 'store'])->middleware('permission:client_control.decisions.create')->name('store');
    Route::get('/{decision}', [$c, 'show'])->whereNumber('decision')->middleware('permission:client_control.decisions.view')->name('show');
    Route::post('/{decision}/actions/{action}', [$c, 'transition'])->whereNumber('decision')->where('action','submit|approve|publish|withdraw|close')->middleware('permission:client_control.decisions.view')->name('transition');
    Route::post('/{decision}/responses/{response}/acknowledge', [$c, 'acknowledge'])->whereNumber('decision')->whereNumber('response')->middleware('permission:client_control.decisions.acknowledge')->name('acknowledge');
    Route::get('/{decision}/files/{file}/download', [$c, 'download'])->whereNumber('decision')->whereNumber('file')->middleware('permission:client_control.decisions.view')->name('files.download');
    // Phase 4A — draft editing (internal ERP only)
    Route::get('/{decision}/edit', [$c, 'edit'])->whereNumber('decision')->middleware('permission:client_control.decisions.update')->name('edit');
    Route::put('/{decision}', [$c, 'update'])->whereNumber('decision')->middleware('permission:client_control.decisions.update')->name('update');

    Route::post('/{decision}/clarifications/{clarification}/reply', [$c, 'replyClarification'])
    ->whereNumber('decision')->whereNumber('clarification')
    ->middleware('permission:client_control.decisions.update')
    ->name('clarifications.reply');

    });

Route::get('/projects/{project}/decisions', [\App\Http\Controllers\ClientControl\ClientDecisionPortalController::class, 'index'])->whereNumber('project')->name('decisions.index');
Route::get('/projects/{project}/decisions/{decision}', [\App\Http\Controllers\ClientControl\ClientDecisionPortalController::class, 'show'])->whereNumber('project')->whereNumber('decision')->name('decisions.show');
Route::post('/projects/{project}/decisions/{decision}/respond', [\App\Http\Controllers\ClientControl\ClientDecisionPortalController::class, 'respond'])->middleware('throttle:5,1')->whereNumber('project')->whereNumber('decision')->name('decisions.respond');
Route::get('/projects/{project}/decisions/{decision}/files/{file}/download', [\App\Http\Controllers\ClientControl\ClientDecisionPortalController::class, 'download'])->whereNumber('project')->whereNumber('decision')->whereNumber('file')->name('decisions.download');

 /*
    |--------------------------------------------------------------------------
    | Dashboards
    |--------------------------------------------------------------------------
    */

    Route::get('/admin-dashboard', [DashboardController::class, 'admin'])
    ->name('admin-dashboard')
    ->middleware('permission:dashboard.view');

    Route::get('/engineer-dashboard', [DashboardController::class, 'engineer'])
        ->name('engineer-dashboard')
        ->middleware('permission:engineer_dashboard.view');

    Route::get('/pmo-dashboard', [PmoDashboardController::class, 'index'])
        ->name('pmo-dashboard')
        ->middleware('permission:pmo_dashboard.view');

    Route::get('/ceo-dashboard', [DashboardController::class, 'ceo'])
        ->name('ceo-dashboard')
        ->middleware('permission:ceo_dashboard.view');

    Route::get('/accountant-dashboard', [DashboardController::class, 'accountant'])
        ->name('accountant-dashboard')
        ->middleware('permission:accountant_dashboard.view');

    Route::get('/project-progress-dashboard', [ProjectProgressDashboardController::class, 'index'])
        ->name('project-progress-dashboard.index')
        ->middleware('permission:project_progress_dashboard.view');

    Route::get('/project-dashboard/{project}', [ProjectDashboardController::class, 'show'])
        ->name('project-dashboard.show')
        ->middleware('permission:project_dashboard.view');

    Route::get('/project-health-dashboard', [ProjectHealthDashboardController::class, 'index'])
        ->name('project-health-dashboard.index')
        ->middleware('permission:project_health_dashboard.view');

    Route::get('/pmo-exception-dashboard', [PmoExceptionDashboardController::class, 'index'])
        ->name('pmo-exception-dashboard.index')
        ->middleware('permission:pmo_exception_dashboard.view');

    Route::get('/engineer-productivity', [DashboardController::class, 'engineerProductivity'])
        ->name('engineer-productivity')
        ->middleware('permission:reports.view');

Route::middleware(['auth'])->group(function () {

    Route::resource(
        'activity-material-mappings',
        App\Http\Controllers\ActivityMaterialMappingController::class
    );

/*
|==========================================================================
| CLIENT CONTROL — ERP ADMIN DOCUMENT VAULT
|==========================================================================
*/
    Route::prefix('client-control/vault')->name('client-control.admin.vault.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ClientControl\ClientVaultController::class, 'index'])->middleware('permission:client_control.documents.view')->name('index');
    Route::post('/', [\App\Http\Controllers\ClientControl\ClientVaultController::class, 'store'])->middleware('permission:client_control.documents.upload')->name('store');
    Route::get('/{document}', [\App\Http\Controllers\ClientControl\ClientVaultController::class, 'show'])->whereNumber('document')->middleware('permission:client_control.documents.view')->name('show');
    Route::post('/{document}/revisions', [\App\Http\Controllers\ClientControl\ClientVaultController::class, 'revise'])->whereNumber('document')->middleware('permission:client_control.documents.upload')->name('revise');
    Route::post('/{document}/actions/{action}', [\App\Http\Controllers\ClientControl\ClientVaultController::class, 'transition'])->whereNumber('document')->where('action','submit|verify|approve|publish|reject')->middleware('permission:client_control.documents.view')->name('transition');
    Route::post('/{document}/withdraw', [\App\Http\Controllers\ClientControl\ClientVaultController::class, 'withdraw'])->whereNumber('document')->middleware('permission:client_control.documents.withdraw')->name('withdraw');
    Route::get('/{document}/versions/{version}/download', [\App\Http\Controllers\ClientControl\ClientVaultController::class, 'download'])->whereNumber('document')->whereNumber('version')->middleware('permission:client_control.documents.view')->name('download');
});

});

Route::resource('material-specifications', MaterialSpecificationController::class)
    ->middlewareFor(['index', 'show'], 'permission:material_specifications.view')
    ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:material_specifications.manage');

/*
|--------------------------------------------------------------------------
| Product Master
|--------------------------------------------------------------------------
|
| Canonical Materials Product Master.
| Viewing requires materials.view.
| Any master-data modification requires materials.manage.
|
*/

Route::get('/material-types', [MaterialTypeController::class, 'index'])
    ->name('material-types.index')
    ->middleware('permission:materials.view');

Route::get('/material-types/create', [MaterialTypeController::class, 'create'])
    ->name('material-types.create')
    ->middleware('permission:materials.manage');

Route::post('/material-types', [MaterialTypeController::class, 'store'])
    ->name('material-types.store')
    ->middleware('permission:materials.manage');

Route::get('/material-types/{material_type}', [MaterialTypeController::class, 'show'])
    ->name('material-types.show')
    ->middleware('permission:materials.view');

Route::get('/material-types/{material_type}/edit', [MaterialTypeController::class, 'edit'])
    ->name('material-types.edit')
    ->middleware('permission:materials.manage');

Route::match(['put', 'patch'], '/material-types/{material_type}', [MaterialTypeController::class, 'update'])
    ->name('material-types.update')
    ->middleware('permission:materials.manage');

Route::delete('/material-types/{material_type}', [MaterialTypeController::class, 'destroy'])
    ->name('material-types.destroy')
    ->middleware('permission:materials.manage');


    /*
|--------------------------------------------------------------------------
| Product ↔ Brand Associations
|--------------------------------------------------------------------------
|
| Canonical Product-first Brand mapping.
| These routes manage material_product_brand only.
| They do not create/delete Brand Master records.
|
*/

Route::post(
    '/material-types/{material_type}/brands',
    [MaterialTypeController::class, 'storeBrandMapping']
)
    ->name('material-types.brands.store')
    ->middleware('permission:materials.manage');

Route::put(
    '/material-types/{material_type}/brands/{materialProductBrand}',
    [MaterialTypeController::class, 'updateBrandMapping']
)
    ->name('material-types.brands.update')
    ->middleware('permission:materials.manage');

Route::patch(
    '/material-types/{material_type}/brands/{materialProductBrand}/toggle-status',
    [MaterialTypeController::class, 'toggleBrandMapping']
)
    ->name('material-types.brands.toggle-status')
    ->middleware('permission:materials.manage');


/*
|--------------------------------------------------------------------------
| Product Variant & Attributes Management
|--------------------------------------------------------------------------
| Existing Product Master and Bible mappings are preserved.
| All modifications require materials.manage permission.
*/

Route::post(
    '/material-types/{material_type}/variants',
    [MaterialVariantController::class, 'store']
)
    ->name('material-types.variants.store')
    ->middleware('permission:materials.manage');

Route::put(
    '/material-types/{material_type}/variants/{materialVariant}',
    [MaterialVariantController::class, 'update']
)
    ->name('material-types.variants.update')
    ->middleware('permission:materials.manage');

Route::patch(
    '/material-types/{material_type}/variants/{materialVariant}/toggle-status',
    [MaterialVariantController::class, 'toggleStatus']
)
    ->name('material-types.variants.toggle-status')
    ->middleware('permission:materials.manage');

Route::resource('material-grades', MaterialGradeController::class)
    ->middlewareFor(['index', 'show'], 'permission:material_grades.view')
    ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:material_grades.manage');

Route::patch(
    'material-received/{materialReceived}/accountant-verify',
    [MaterialReceivedController::class, 'accountantVerify']
)
    ->middleware('permission:material_received.accountant_verify')
    ->name('material-received.accountant-verify');

Route::post('material-received/{materialReceived}/bill-photos', [MaterialReceivedController::class, 'addBillPhotos'])
    ->middleware('permission:material_received.create|material_received.edit|material_received.approve|material_received.accountant_verify')
    ->name('material-received.bill-photos');

/* ROUTE SECTION: HR */
Route::prefix('hr')->name('hr.')->group(function (): void {
    Route::middleware('permission:employees.manage')->group(function (): void {
        Route::get('employees/create', [EmployeeController::class, 'create'])->name('employees.create');
        Route::post('employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
        Route::put('employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::post('attendance', [EmployeeAttendanceController::class, 'store'])->name('attendance.store');
        Route::post('salaries', [SalaryController::class, 'store'])->name('salaries.store');
        Route::post('salaries/{employee}/link', [SalaryController::class, 'link'])->name('salaries.link');
        Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy')->middleware('testing');
        Route::get('rules', [SalaryRuleController::class, 'edit'])->name('rules.edit');
        Route::patch('rules', [SalaryRuleController::class, 'update'])->name('rules.update');
    });
    Route::middleware('permission:employees.view')->group(function (): void {
        Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show')->whereNumber('employee');
        Route::get('attendance', [EmployeeAttendanceController::class, 'index'])->name('attendance.index');
    });
});

/* ROUTE SECTION: ACCOUNTS */
Route::prefix('accounts')->name('accounts.')->group(function (): void {
    Route::middleware('permission:accounts.view')->group(function (): void {
        Route::get('bills', [AccountBillController::class, 'index'])->name('bills.index');
        Route::get('bills/paid', [AccountBillController::class, 'paid'])->name('bills.paid');
        Route::get('bills/excel', [AccountBillController::class, 'export'])->name('bills.export');
        Route::get('bills/{bill}', [AccountBillController::class, 'show'])->name('bills.show')->whereNumber('bill');
        Route::get('monthly', [MonthlyExpenseController::class, 'index'])->name('monthly.index');
        Route::get('balances', [AccountBillController::class, 'balances'])->name('balances');
        Route::get('odoo', [OdooHistoryController::class, 'index'])->name('odoo.index');
        Route::get('odoo/excel', [OdooHistoryController::class, 'export'])->name('odoo.export');
        Route::get('odoo/{entry}', [OdooHistoryController::class, 'show'])->name('odoo.show')->whereNumber('entry');
        Route::get('payments', [AccountPaymentController::class, 'index'])->name('payments.index');
        Route::get('payments/excel', [AccountPaymentController::class, 'export'])->name('payments.export');
        Route::get('payments/{payment}', [AccountPaymentController::class, 'show'])->name('payments.show')->whereNumber('payment');
    });

    Route::middleware('permission:accounts.manage')->group(function (): void {
        Route::get('bills/create', [AccountBillController::class, 'create'])->name('bills.create');
        Route::post('bills', [AccountBillController::class, 'store'])->name('bills.store');
        Route::get('bills/{bill}/edit', [AccountBillController::class, 'edit'])->name('bills.edit');
        Route::put('bills/{bill}', [AccountBillController::class, 'update'])->name('bills.update');
        Route::post('bills/{bill}/files', [AccountBillController::class, 'addFiles'])->name('bills.files');
        Route::patch('bills/{bill}/pay-by', [AccountBillController::class, 'payBy'])->name('bills.pay-by');
        Route::patch('bills/{bill}/cancel', [AccountBillController::class, 'cancel'])->name('bills.cancel');
        Route::patch('bills/{bill}/check', [AccountBillController::class, 'check'])->name('bills.check');
        Route::patch('bills/{bill}/send-back', [AccountBillController::class, 'sendBack'])->name('bills.send-back');
        Route::patch('bills/{bill}/urgent', [AccountApprovalController::class, 'urgent'])->name('bills.urgent');
        Route::patch('bills/{bill}/approved-by-call', [AccountApprovalController::class, 'byCall'])->name('bills.by-call');
        Route::patch('bills/{bill}/ask-again', [AccountApprovalController::class, 'askAgain'])->name('bills.ask-again');
        // Changes at any stage. These exist only in testing mode.
        Route::middleware('testing')->group(function (): void {
            Route::delete('bills/{bill}', [AccountBillController::class, 'destroy'])->name('bills.destroy');
            Route::delete('contracts/{job}', [ContractorJobController::class, 'destroy'])->name('contracts.destroy');
            Route::get('payments/{payment}/edit', [AccountPaymentController::class, 'edit'])->name('payments.edit');
            Route::put('payments/{payment}', [AccountPaymentController::class, 'update'])->name('payments.update');
            Route::delete('payments/{payment}', [AccountPaymentController::class, 'destroy'])->name('payments.destroy');
            Route::delete('monthly/types/{type}', [MonthlyExpenseController::class, 'removeType'])->name('monthly.remove-type');
        });
        Route::get('payments/create', [AccountPaymentController::class, 'create'])->name('payments.create');
        Route::post('payments', [AccountPaymentController::class, 'store'])->name('payments.store');
        Route::post('payments/{payment}/files', [AccountPaymentController::class, 'addFiles'])->name('payments.files');
        Route::patch('payments/{payment}/cancel', [AccountPaymentController::class, 'cancel'])->name('payments.cancel');
        Route::post('monthly/bills', [MonthlyExpenseController::class, 'add'])->name('monthly.add');
        Route::post('monthly/types', [MonthlyExpenseController::class, 'addType'])->name('monthly.add-type');
        Route::patch('monthly/instructions/{instruction}/noted', [MonthlyExpenseController::class, 'note'])->name('monthly.note');
        Route::post('odoo/sheets', [OdooHistoryController::class, 'import'])->name('odoo.import');
        Route::post('odoo/move', [OdooHistoryController::class, 'moveSeveral'])->name('odoo.move-several');
        Route::post('odoo/{entry}/move', [OdooHistoryController::class, 'move'])->name('odoo.move')->whereNumber('entry');
        Route::patch('odoo/sort', [OdooHistoryController::class, 'sort'])->name('odoo.sort');

        Route::get('money-accounts', [MoneyAccountController::class, 'index'])->name('money-accounts.index');
        Route::post('money-accounts', [MoneyAccountController::class, 'store'])->name('money-accounts.store');
        Route::put('money-accounts/{moneyAccount}', [MoneyAccountController::class, 'update'])->name('money-accounts.update');
    });

    Route::middleware('permission:accounts.approve')->group(function (): void {
        Route::get('releases', [VendorReleaseController::class, 'index'])->name('releases.index');
        Route::post('releases', [VendorReleaseController::class, 'store'])->name('releases.store');
        Route::patch('releases/take-back', [VendorReleaseController::class, 'takeBack'])->name('releases.take-back');
        Route::patch('releases/day', [VendorReleaseController::class, 'day'])->name('releases.day');
        Route::get('approval-limit', [ApprovalLimitController::class, 'edit'])->name('approval-limit.edit');
        Route::patch('approval-limit', [ApprovalLimitController::class, 'update'])->name('approval-limit.update');
        Route::get('approvals', [AccountApprovalController::class, 'index'])->name('approvals.index');
        Route::patch('approvals/approve', [AccountApprovalController::class, 'approve'])->name('approvals.approve');
        Route::post('monthly/instructions', [MonthlyExpenseController::class, 'store'])->name('monthly.store');
        Route::patch('monthly/instructions/{instruction}/take-back', [MonthlyExpenseController::class, 'withdraw'])->name('monthly.withdraw');
        Route::patch('approvals/{bill}/reject', [AccountApprovalController::class, 'reject'])->name('approvals.reject');
        Route::patch('approvals/{bill}/confirm-call', [AccountApprovalController::class, 'confirmCall'])->name('approvals.confirm-call');
    });

    Route::middleware('permission:contractor_jobs.view')->group(function (): void {
        Route::get('contractors', [AccountContractorController::class, 'index'])->name('contractors.index');
        Route::get('contractors/{contractor}', [AccountContractorController::class, 'show'])->name('contractors.show');
        Route::get('contracts', [ContractorJobController::class, 'index'])->name('contracts.index');
        Route::get('contracts/{job}', [ContractorJobController::class, 'show'])->name('contracts.show')->whereNumber('job');
    });

    Route::middleware('permission:contractor_jobs.manage')->group(function (): void {
        Route::patch('contractors/{contractor}/terms', [AccountContractorController::class, 'terms'])->name('contractors.terms');
        Route::get('contracts/create', [ContractorJobController::class, 'create'])->name('contracts.create');
        Route::post('contracts', [ContractorJobController::class, 'store'])->name('contracts.store');
        Route::get('contracts/{job}/edit', [ContractorJobController::class, 'edit'])->name('contracts.edit');
        Route::put('contracts/{job}', [ContractorJobController::class, 'update'])->name('contracts.update');
        Route::patch('contracts/{job}/award', [ContractorJobController::class, 'award'])->name('contracts.award');
        Route::post('contracts/{job}/extra', [ContractorJobController::class, 'addExtra'])->name('contracts.extra');
        Route::get('contract-types', [ContractTypeController::class, 'index'])->name('contracts.types.index');
        Route::post('contract-types', [ContractTypeController::class, 'store'])->name('contracts.types.store');
        Route::put('contract-types/{type}', [ContractTypeController::class, 'update'])->name('contracts.types.update');
    });

    Route::middleware('permission:contractor_jobs.approve')->group(function (): void {
        Route::patch('contracts/{job}/approve', [ContractorJobController::class, 'approve'])->name('contracts.approve');
        Route::patch('contracts/{job}/correct', [ContractorJobController::class, 'reopen'])->name('contracts.reopen');
        Route::patch('contracts/{job}/close', [ContractorJobController::class, 'close'])->name('contracts.close');
        Route::patch('bills/{bill}/release', [AccountContractorController::class, 'release'])->name('contractors.release');
    });

    Route::middleware('permission:accounts.manage')->group(function (): void {
        Route::get('contractors/{contractor}/attendance', [ContractorAttendanceController::class, 'show'])->name('contractors.attendance');
        Route::post('contractors/{contractor}/attendance', [ContractorAttendanceController::class, 'store'])->name('contractors.attendance.bill');
        Route::post('contractors/{contractor}/attendance/covered', [ContractorAttendanceController::class, 'cover'])->name('contractors.attendance.cover');
        Route::patch('contractors/{contractor}/missing-rates', [ContractorAttendanceController::class, 'rates'])->name('contractors.rates');
        Route::patch('contracts/{job}/labour-days', [ContractorAttendanceController::class, 'uncover'])->name('contracts.uncover');
        Route::post('contracts/{job}/bill', [ContractorJobController::class, 'bill'])->name('contracts.bill');
    });

    Route::patch('contracts/{job}/extra/{item}', [ContractorJobController::class, 'decideExtra'])->name('contracts.extra.decide')->middleware('permission:contract_extras.approve');

    Route::middleware('permission:project_costs.view')->group(function (): void {
        Route::get('project-costs', [ProjectCostController::class, 'index'])->name('costs.index');
        Route::get('project-costs/{project}', [ProjectCostController::class, 'show'])->name('costs.show');
        Route::get('spending', [SpendingReportController::class, 'index'])->name('spending.index');
        Route::get('spending/download/{format}', [SpendingReportController::class, 'download'])->name('spending.download')->whereIn('format', ['excel', 'pdf']);
        Route::get('item-prices', [ItemPriceController::class, 'index'])->name('prices.index');
        Route::get('item-prices/download/{format}', [ItemPriceController::class, 'download'])->name('prices.download')->whereIn('format', ['excel', 'pdf']);
        Route::get('item-prices/{item}', [ItemPriceController::class, 'show'])->name('prices.show')->whereNumber('item');
    });

    Route::middleware('permission:client_collections.view')->group(function (): void {
        Route::get('collections', [ClientCollectionController::class, 'index'])->name('collections.index');
        Route::get('collections/excel', [ClientCollectionController::class, 'export'])->name('collections.export');
        Route::get('collections/{project}', [ClientCollectionController::class, 'show'])->name('collections.show')->whereNumber('project');
    });
    Route::middleware('permission:client_collections.complete')->group(function (): void {
        Route::patch('collections/stages/{stage}/complete', [ClientCollectionController::class, 'complete'])->name('collections.complete');
        Route::patch('collections/stages/{stage}/reopen', [ClientCollectionController::class, 'reopen'])->name('collections.reopen');
    });
    Route::middleware('permission:client_collections.receive')->group(function (): void {
        Route::get('collections/{project}/receive', [ClientReceiptController::class, 'create'])->name('collections.receive')->whereNumber('project');
        Route::post('collections/{project}/receive', [ClientReceiptController::class, 'store'])->name('collections.store')->whereNumber('project');
        Route::patch('collections/{project}/paid-before', [ClientCollectionController::class, 'paidBefore'])->name('collections.paid-before')->whereNumber('project');
        Route::post('client-receipts/{receipt}/files', [ClientReceiptController::class, 'addFiles'])->name('collections.files');
        Route::delete('client-receipts/{receipt}', [ClientReceiptController::class, 'destroy'])->name('collections.destroy')->middleware('testing');
        Route::patch('client-receipts/{receipt}/cancel', [ClientReceiptController::class, 'cancel'])->name('collections.cancel');
    });

    Route::resource('expenses', AccountExpenseController::class)->only(['index', 'create', 'store', 'edit', 'update'])->middleware('permission:accounts.expenses');
    Route::get('files/{file}', AccountFileController::class)->name('files.show')->middleware('permission:accounts.view|accounts.expenses|client_collections.view');
});

    // Read-only Material Bible category-first browsing for Material Requirements.
    Route::get('/materials/bible-catalogue', MaterialBibleCatalogueController::class)
        ->name('materials.bible-catalogue')
        ->middleware('permission:material_required.view|materials.manage|material_types.approve');

    Route::get('/materials/product-search', ProductSearchController::class)
    ->name('materials.product-search');

    /*
    | Adding products, sizes, grades, brands and specifications from entry forms.
    | What engineers add works at once and waits for Admin / PMO under product-reviews.
    */
    Route::middleware('permission:material_required.create|material_required.edit|material_received.create|material_received.edit|material_dispatches.create|material_dispatches.edit|materials.manage|material_types.approve')
        ->controller(ProductQuickAddController::class)
        ->group(function () {
            Route::post('/materials/quick-products', 'storeProduct')->name('materials.quick-products.store');
            Route::post('/materials/products/{materialType}/options', 'storeOption')->name('materials.product-options.store');
            Route::get('/materials/brand-names', 'brandNames')->name('materials.brand-names');
        });

    Route::middleware('permission:materials.manage|material_types.approve')
        ->controller(ProductQuickAddController::class)
        ->whereIn('type', ProductCatalogueService::OPTION_TYPES)
        ->whereNumber('option')
        ->group(function () {
            Route::patch('/materials/products/{materialType}/options/{type}/{option}', 'updateOption')->name('materials.product-options.update');
            Route::delete('/materials/products/{materialType}/options/{type}/{option}', 'destroyOption')->name('materials.product-options.destroy');
        });

    Route::middleware('permission:material_types.approve')
        ->controller(ProductReviewController::class)
        ->prefix('product-reviews')
        ->name('product-reviews.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{productReview}', 'show')->name('show');
            Route::post('/{productReview}/approve', 'approve')->name('approve');
            Route::post('/{productReview}/join', 'join')->name('join');
            Route::post('/{productReview}/reject', 'reject')->name('reject');
        });

    Route::view('/product-search-test', 'product-search-test')
    ->name('product-search-test')
    ->middleware('role:Admin');

    Route::get(
    '/materials/products/{materialType}/dependencies',
    ProductDependencyController::class
)->name('materials.product-dependencies');

  /*  Route::prefix('work-done')
    ->name('work-done.')
    ->group(function () {
        Route::get('/', [DprWorkItemController::class, 'index'])
            ->name('index');

        Route::get('/create', [DprWorkItemController::class, 'create'])
            ->name('create');

        Route::post('/', [DprWorkItemController::class, 'store'])
            ->name('store');

        Route::get('/{workDone}', [DprWorkItemController::class, 'show'])
            ->name('show');

        Route::get('/{workDone}/edit', [DprWorkItemController::class, 'edit'])
            ->name('edit');

        Route::put('/{workDone}', [DprWorkItemController::class, 'update'])
            ->name('update');

        Route::delete('/{workDone}', [DprWorkItemController::class, 'destroy'])
            ->name('destroy');*/

        Route::delete(
            '/{workDone}/photos/{photo}',
            [DprWorkItemController::class, 'destroyPhoto']
        )->name('photos.destroy');

        Route::get(
    '/construction-work-package-materials',
    [ConstructionWorkPackageMaterialController::class, 'index']
)
    ->middleware('permission:construction_work_packages.view')
    ->name('construction-work-package-materials.index');

Route::post(
    '/construction-work-package-materials',
    [ConstructionWorkPackageMaterialController::class, 'store']
)
    ->middleware('permission:construction_work_packages.manage')
    ->name('construction-work-package-materials.store');

Route::put(
    '/construction-work-package-materials/{mapping}',
    [ConstructionWorkPackageMaterialController::class, 'update']
)
    ->middleware('permission:construction_work_packages.manage')
    ->name('construction-work-package-materials.update');

Route::patch(
    '/construction-work-package-materials/{mapping}/status',
    [ConstructionWorkPackageMaterialController::class, 'toggleStatus']
)
    ->middleware('permission:construction_work_packages.manage')
    ->name('construction-work-package-materials.toggle-status');

Route::patch(
    '/construction-work-package-materials/{mapping}/preferred',
    [ConstructionWorkPackageMaterialController::class, 'makePreferred']
)
    ->middleware('permission:construction_work_packages.manage')
    ->name('construction-work-package-materials.make-preferred');
    // Labour Group Master: same permissions as the Labour Master it organises.
Route::get('/labour-groups', [LabourGroupController::class, 'index'])
    ->name('labour-groups.index')
    ->middleware('permission:labour_masters.view');
Route::post('/labour-groups', [LabourGroupController::class, 'store'])
    ->name('labour-groups.store')
    ->middleware('permission:labour_masters.create');
Route::put('/labour-groups/{labourGroup}', [LabourGroupController::class, 'update'])
    ->name('labour-groups.update')
    ->middleware('permission:labour_masters.edit');
Route::patch('/labour-groups/{labourGroup}/toggle-status', [LabourGroupController::class, 'toggleStatus'])
    ->name('labour-groups.toggle-status')
    ->middleware('permission:labour_masters.toggle_status');
Route::get('/labour-groups/assignments/manage', [LabourGroupController::class, 'assignments'])
    ->name('labour-groups.assignments')
    ->middleware('permission:labour_masters.edit');
Route::put('/labour-groups/assignments/manage', [LabourGroupController::class, 'updateAssignments'])
    ->name('labour-groups.assignments.update')
    ->middleware('permission:labour_masters.edit');

// Admin / PMO Weekly Attendance bulk-entry tool.
Route::get('/weekly-attendance', [WeeklyAttendanceController::class, 'index'])
    ->name('weekly-attendance.index');
Route::post('/weekly-attendance', [WeeklyAttendanceController::class, 'store'])
    ->name('weekly-attendance.store');

    Route::get(
    '/material-requirements/{materialRequirement}/pdf',
    [MaterialRequirementController::class, 'exportPdf']
)->name('material-requirements.pdf')
    ->middleware('permission:material_required.view');

    // Admin / PMO tool: same permission as the mapping queue.
    Route::prefix('material-catalog-mapping')
    ->middleware('permission:mapping_queue.manage')
    ->name('material-catalog-mapping.')
    ->group(function () {
        Route::get('/', [MaterialCatalogMappingController::class, 'index'])
            ->name('index');

        Route::get('/search-catalogue', [MaterialCatalogMappingController::class, 'searchCatalogue'])
            ->name('search-catalogue');

        Route::get('/search-material-types', [MaterialCatalogMappingController::class, 'searchMaterialTypes'])
            ->name('search-material-types');

        Route::get('/{materialCatalogItem}/form-data', [MaterialCatalogMappingController::class, 'formData'])
            ->name('form-data');

        Route::post('/{materialCatalogItem}/map-existing', [MaterialCatalogMappingController::class, 'mapExisting'])
            ->name('map-existing');

        Route::post('/{materialCatalogItem}/create-material', [MaterialCatalogMappingController::class, 'createMaterial'])
            ->name('create-material');

        Route::delete('/{materialCatalogItem}/unmap', [MaterialCatalogMappingController::class, 'unmap'])
            ->name('unmap');
    });

    /*
|--------------------------------------------------------------------------
| Work Done v2 / Daily Work Execution
|--------------------------------------------------------------------------
|
| Replace the OLD work-done route group that points to DprWorkItemController
| with this block. Keep this inside your existing auth / role / permission
| middleware area.
|
*/

/* ROUTE SECTION: WORK DONE — EXECUTION ROUTES */
Route::prefix('work-done')
    ->name('work-done.')
    ->group(function () {

    /*
|--------------------------------------------------------------------------
| Canonical Work Execution Catalogue
|--------------------------------------------------------------------------
| Operational catalogue data only.
| These routes inherit the existing auth middleware.
*/

Route::get(
    '/work-packages',
    [WorkActivitySearchController::class, 'packages']
)->name('work-packages');

Route::get(
    '/work-sections',
    [WorkActivitySearchController::class, 'sections']
)->name('work-sections');

Route::get(
    '/work-activities',
    [WorkActivitySearchController::class, 'activities']
)->name('work-activities');

Route::get(
    '/search-activities',
    [WorkActivitySearchController::class, 'search']
)->name('search-activities');

        Route::get(
            '/available-materials',
            [WorkDoneController::class, 'availableMaterials']
        )->name('available-materials');

        // Above /{workDone}, which would otherwise answer this address with "not found".
        Route::get('/available-labour', [WorkDoneController::class, 'availableLabour'])->name('available-labour');

        Route::get(
            '/',
            [WorkDoneController::class, 'index']
        )->name('index');

        Route::get(
            '/create',
            [WorkDoneController::class, 'create']
        )->name('create');

        Route::post(
            '/',
            [WorkDoneController::class, 'store']
        )->name('store');

        Route::get(
            '/{workDone}',
            [WorkDoneController::class, 'show']
        )->name('show');

        Route::get(
            '/{workDone}/edit',
            [WorkDoneController::class, 'edit']
        )->name('edit');

        Route::put(
            '/{workDone}',
            [WorkDoneController::class, 'update']
        )->name('update');

        Route::delete(
            '/{workDone}',
            [WorkDoneController::class, 'destroy']
        )->name('destroy');
    });

    Route::prefix('client-control/payments')
    ->name('client-control.admin.payments.')
    ->controller(\App\Http\Controllers\ClientControl\ClientPaymentAdminController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{project}', 'show')->whereNumber('project')->name('show');
        Route::post('/{project}/contract', 'storeContract')->whereNumber('project')->name('contract.store');
        Route::post('/{project}/milestones', 'storeMilestone')->whereNumber('project')->name('milestones.store');
        Route::patch('/{project}/milestones/{milestone}', 'updateMilestone')->whereNumber('project')->whereNumber('milestone')->name('milestones.update');
        Route::post('/{project}/milestones/{milestone}/archive', 'archiveMilestone')->whereNumber('project')->whereNumber('milestone')->name('milestones.archive');
        Route::post('/{project}/milestones/{milestone}/move', 'moveMilestone')->whereNumber('project')->whereNumber('milestone')->name('milestones.move');
        // Split a payment milestone
Route::post(
    '/{project}/milestones/{milestone}/split',
    'splitMilestone'
)->name('milestones.split');

// Verify a recorded payment receipt
Route::post(
    '/{project}/receipts/{receipt}/verify',
    'verifyReceipt'
)->name('receipts.verify');

 Route::post('/{project}/master-stages/load', 'loadStageMaster')->name('master.load');
 Route::post(
    '/{project}/schedule/save',
    'saveInlineSchedule'
)->name('schedule.save');

Route::post(
    '/{project}/publish',
    [\App\Http\Controllers\ClientControl\ClientPaymentPublicationController::class, 'publish']
)->middleware('permission:client_control.payments.publish')
 ->name('publish');
Route::get(
    '/{project}/receipts',
    'receiptsIndex'
)->name('receipts.index');

Route::post(
    '/{project}/receipts/{receipt}/void',
    'voidReceipt'
)->name('receipts.void');
        });
/* ROUTE SECTION: CLIENT CONTROL — QA/QC PROJECT REGISTER (PHASE 2) */
Route::prefix('client-control/quality/register')->name('client-control.admin.quality.register.')->group(function () {
    $controller = \App\Http\Controllers\ClientControl\ClientQualityProjectRegisterController::class;
    Route::get('/', [$controller, 'index'])->middleware('permission:client_control.quality.view')->name('index');
    Route::post('/assign', [$controller, 'assign'])->middleware('permission:client_control.quality.project.manage')->name('assign');
    Route::post('/{test}/results', [$controller, 'record'])->whereNumber('test')->middleware('permission:client_control.quality.results.create')->name('record');
    Route::post('/results/{result}/{action}', [$controller, 'transition'])->whereNumber('result')->where('action','submit|verify|approve|return|publish|withdraw')->middleware('permission:client_control.quality.view')->name('transition');
    Route::get('/evidence/{evidence}', [$controller, 'evidence'])->whereNumber('evidence')->middleware('permission:client_control.quality.view')->name('evidence');
});

/* ROUTE SECTION: CLIENT CONTROL — QA/QC QUALITY MANAGEMENT (PHASE 1) */
Route::prefix('client-control/quality')->name('client-control.admin.quality.')->group(function () {
    $controller = \App\Http\Controllers\ClientControl\ClientQualityTestMasterController::class;
    Route::get('/tests', [$controller, 'index'])->middleware('permission:client_control.quality.view')->name('tests.index');
    Route::post('/tests', [$controller, 'store'])->middleware('permission:client_control.quality.master.manage')->name('tests.store');
    Route::put('/tests/{test}', [$controller, 'update'])->whereNumber('test')->middleware('permission:client_control.quality.master.manage')->name('tests.update');
    Route::patch('/tests/{test}/status', [$controller, 'status'])->whereNumber('test')->middleware('permission:client_control.quality.master.manage')->name('tests.status');
});

/*
|==========================================================================
| CLIENT CONTROL — ERP ADMIN CLIENTS AND PUBLICATIONS
|==========================================================================
*/
Route::prefix('client-control')->name('client-control.admin.')->group(function () {
    Route::get('/clients', [\App\Http\Controllers\ClientControl\ClientAdminController::class, 'index'])
        ->middleware('permission:client_control.view')->name('index');
    Route::post('/clients', [\App\Http\Controllers\ClientControl\ClientAdminController::class, 'store'])
        ->middleware('permission:client_control.manage_access')->name('store');
    Route::post('/clients/{clientUser}/activate', [\App\Http\Controllers\ClientControl\ClientAdminController::class, 'activate'])
        ->middleware('permission:client_control.manage_access')->name('activate');
    Route::post('/clients/{clientUser}/deactivate', [\App\Http\Controllers\ClientControl\ClientAdminController::class, 'deactivate'])
        ->middleware('permission:client_control.manage_access')->name('deactivate');
    Route::post('/clients/{clientUser}/grants', [\App\Http\Controllers\ClientControl\ClientAdminController::class, 'grant'])
        ->middleware('permission:client_control.manage_access')->name('grant');
    Route::post('/grants/{grant}/approve', [\App\Http\Controllers\ClientControl\ClientAdminController::class, 'approve'])
        ->middleware('permission:client_control.manage_access')->name('approve');
    Route::post('/grants/{grant}/revoke', [\App\Http\Controllers\ClientControl\ClientAdminController::class, 'revoke'])
        ->middleware('permission:client_control.manage_access')->name('revoke');

          Route::patch('/clients/{clientUser}/details', [\App\Http\Controllers\ClientControl\ClientAdminController::class, 'updateDetails'])
    ->middleware('permission:client_control.manage_access')->name('update-details');
Route::post('/clients/{clientUser}/reset-password', [\App\Http\Controllers\ClientControl\ClientAdminController::class, 'resetPassword'])
    ->middleware('permission:client_control.manage_access')->name('reset-password');

    // Release A2: publication workflow (ERP guard inherited from parent group).
    Route::prefix('publications')->name('publications.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ClientControl\ClientPublicationController::class, 'index'])
            ->middleware('permission:client_control.view')->name('index');
        Route::post('/', [\App\Http\Controllers\ClientControl\ClientPublicationController::class, 'store'])
            ->middleware('permission:client_control.publish')->name('store');
        Route::post('/{publication}/approve', [\App\Http\Controllers\ClientControl\ClientPublicationController::class, 'approve'])
            ->whereNumber('publication')->middleware('permission:client_control.approve')->name('approve');
        Route::post('/{publication}/publish', [\App\Http\Controllers\ClientControl\ClientPublicationController::class, 'publish'])
            ->whereNumber('publication')->middleware('permission:client_control.publish')->name('publish');
        Route::post('/{publication}/withdraw', [\App\Http\Controllers\ClientControl\ClientPublicationController::class, 'withdraw'])
            ->whereNumber('publication')->middleware('permission:client_control.withdraw')->name('withdraw');
    });
});

/*
|==========================================================================
| CLIENT CONTROL — ERP ADMIN PROGRESS REPORTS
|==========================================================================
*/
Route::prefix('client-control/reports')->name('client-control.admin.reports.')->group(function () {
    $controller = \App\Http\Controllers\ClientControl\ClientProgressReportController::class;
    Route::get('/', [$controller, 'index'])->middleware('permission:client_control.view')->name('index');
    Route::get('/create', [$controller, 'create'])->middleware('permission:client_control.report_draft')->name('create');
    Route::post('/', [$controller, 'store'])->middleware('permission:client_control.report_draft')->name('store');
    Route::get('/{report}/edit', [$controller, 'edit'])->whereNumber('report')->middleware('permission:client_control.view')->name('edit');
    Route::put('/{report}', [$controller, 'update'])->whereNumber('report')->middleware('permission:client_control.report_draft')->name('update');
    Route::post('/{report}/submit', [$controller, 'submit'])->whereNumber('report')->middleware('permission:client_control.report_submit')->name('submit');
    Route::post('/{report}/pm-verify', [$controller, 'pmVerify'])->whereNumber('report')->middleware('permission:client_control.report_pm_verify')->name('pm-verify');
    Route::post('/{report}/review', [$controller, 'review'])->whereNumber('report')->middleware('permission:client_control.view')->name('review');
});

Route::patch(
    '/{project}/stages/{stage}',
    [\App\Http\Controllers\ClientControl\ClientWorkProgressController::class, 'updateStage']
)->middleware('permission:client_control.progress.manage')
 ->name('stages.update');

Route::post(
    '/{project}/stages/{stage}/archive',
    [\App\Http\Controllers\ClientControl\ClientWorkProgressController::class, 'archiveStage']
)->middleware('permission:client_control.progress.manage')
 ->name('stages.archive');

Route::post(
    '/{project}/stages/{stage}/restore',
    [\App\Http\Controllers\ClientControl\ClientWorkProgressController::class, 'restoreStage']
)->middleware('permission:client_control.progress.manage')
 ->name('stages.restore');

// Client project detail route is registered under auth:client below.



    /*
    |--------------------------------------------------------------------------
    | Masters
    |--------------------------------------------------------------------------
    */

// Phase 06 Step 2B — insert inside the existing Route::middleware('auth')->group(...).
// Controller independently enforces Admin/PMO role authorization (fail-closed).
Route::prefix('work-done-bible')->name('work-done-bible.')->group(function () {
    Route::get('/project-types', [\App\Http\Controllers\WorkDoneBibleProjectTypeController::class, 'index'])
        ->name('project-types.index');
    Route::post('/project-types', [\App\Http\Controllers\WorkDoneBibleProjectTypeController::class, 'store'])
        ->name('project-types.store');
     
});

Route::prefix('work-done-bible')->name('work-done-bible.')->group(function () {
    Route::get('/project-types', [\App\Http\Controllers\WorkDoneBibleProjectTypeController::class, 'index'])
        ->name('project-types.index');
    Route::post('/project-types', [\App\Http\Controllers\WorkDoneBibleProjectTypeController::class, 'store'])
        ->name('project-types.store');
});

Route::get('/work-done-bible/applicability', [\App\Http\Controllers\WorkDoneBibleApplicabilityController::class, 'index'])
    ->name('work-done-bible.applicability.index');
Route::post('/work-done-bible/applicability', [\App\Http\Controllers\WorkDoneBibleApplicabilityController::class, 'store'])
    ->name('work-done-bible.applicability.store');

    Route::get('/work-done-bible/approved-operations', [\App\Http\Controllers\WorkDoneBibleOperationLookupController::class, 'index'])
    ->name('work-done-bible.approved-operations');

    Route::get('/work-done-bible/templates', [\App\Http\Controllers\WorkDoneBibleTemplateApplicabilityController::class, 'index'])
    ->name('work-done-bible.templates.index');
Route::post('/work-done-bible/templates', [\App\Http\Controllers\WorkDoneBibleTemplateApplicabilityController::class, 'store'])
    ->name('work-done-bible.templates.store');

    Route::post('/{workDone}/items/{item}/verify', [WorkDoneReviewController::class, 'verifyItem'])->name('review.item.verify');
Route::post('/{workDone}/items/{item}/return', [WorkDoneReviewController::class, 'returnItem'])->name('review.item.return');
Route::post('/{workDone}/items/{item}/resubmit', [WorkDoneReviewController::class, 'resubmitItem'])->name('review.item.resubmit');

    Route::get('/work-done-pmo', [\App\Http\Controllers\WorkDoneReviewController::class,'index'])->name('work-done.review.index');
Route::post('/work-done/{workDone}/submit', [\App\Http\Controllers\WorkDoneReviewController::class,'submit'])->name('work-done.review.submit');
Route::post('/work-done/{workDone}/verify', [\App\Http\Controllers\WorkDoneReviewController::class,'verify'])->name('work-done.review.verify');
Route::post('/work-done/{workDone}/return', [\App\Http\Controllers\WorkDoneReviewController::class,'returnForCorrection'])->name('work-done.review.return');

Route::get('rfqs/{rfq}/invitations/{invitation}/editable-pdf', [\App\Http\Controllers\RfqEditablePdfController::class, 'download'])
    ->whereNumber('invitation')
    ->name('rfqs.invitations.editable-pdf');
Route::get('rfqs/comparisons', [\App\Http\Controllers\RfqWorkflowIndexController::class, 'comparisons'])->name('rfqs.comparisons.index');
Route::get('rfqs/awards', [\App\Http\Controllers\RfqWorkflowIndexController::class, 'awards'])->name('rfqs.awards.index');

/* ROUTE SECTION: PROCUREMENT — RFQ ROUTES */
Route::get('/rfqs/requirement-items', [\App\Http\Controllers\RfqController::class, 'requirementItems'])->name('rfqs.requirement-items');
Route::get('/rfqs', [\App\Http\Controllers\RfqController::class, 'index'])->name('rfqs.index');
Route::get('/rfqs/create', [\App\Http\Controllers\RfqController::class, 'create'])->name('rfqs.create');
Route::post('/rfqs', [\App\Http\Controllers\RfqController::class, 'store'])->name('rfqs.store');
Route::get('/rfqs/{rfq}', [\App\Http\Controllers\RfqController::class, 'show'])->name('rfqs.show');

    Route::post('/rfq-invitations/{invitation}/issue-link', [\App\Http\Controllers\RfqVendorAccessController::class, 'issue'])
    ->middleware('throttle:10,1')
    ->name('rfq-invitations.issue-link');

    Route::get('/rfqs/{rfq}/comparison', [
    \App\Http\Controllers\RfqComparisonController::class,
    'show'
])->name('rfqs.comparison');

Route::post('rfqs/{rfq}/awards/review', [\App\Http\Controllers\RfqAwardController::class, 'review'])->name('rfqs.awards.review');
Route::post('rfqs/{rfq}/awards', [\App\Http\Controllers\RfqAwardController::class, 'store'])->name('rfqs.awards.store');
Route::get('rfqs/{rfq}/invitations/{invitation}/print', [\App\Http\Controllers\RfqPrintController::class, 'show'])
    ->whereNumber('invitation')
    ->name('rfqs.invitations.print');



// Phase 06 — Activity-wise PMO Review

Route::post(
    'work-done/{workDone}/items/{item}/verify',
    [\App\Http\Controllers\WorkDoneReviewController::class, 'verifyItem']
)->name('work-done.review.item.verify');

Route::post(
    'work-done/{workDone}/items/{item}/return',
    [\App\Http\Controllers\WorkDoneReviewController::class, 'returnItem']
)->name('work-done.review.item.return');

Route::post(
    'work-done/{workDone}/items/{item}/resubmit',
    [\App\Http\Controllers\WorkDoneReviewController::class, 'resubmitItem']
)->name('work-done.review.item.resubmit');


    /* ROUTE SECTION: PROJECTS — ERP PROJECT MASTER */
Route::resource('projects', ProjectController::class)
    ->except(['destroy'])
    ->middleware('permission:projects.view');

    Route::get('/project-progress', [ProjectController::class, 'progress'])
        ->middleware('permission:projects.view');

    Route::resource('activities', ActivityController::class)
        ->middleware('permission:activities.view');
        /*
|--------------------------------------------------------------------------
| Construction Work Package Master
|--------------------------------------------------------------------------
*/

Route::middleware([
    'permission:construction_work_packages.manage',
])->group(function (): void {

    Route::get(
        '/construction-work-packages/create',
        [ConstructionWorkPackageController::class, 'create']
    )->name('construction-work-packages.create');

    Route::post(
        '/construction-work-packages',
        [ConstructionWorkPackageController::class, 'store']
    )->name('construction-work-packages.store');

    Route::get(
        '/construction-work-packages/{constructionWorkPackage}/edit',
        [ConstructionWorkPackageController::class, 'edit']
    )->name('construction-work-packages.edit');

    Route::match(
        ['put', 'patch'],
        '/construction-work-packages/{constructionWorkPackage}',
        [ConstructionWorkPackageController::class, 'update']
    )->name('construction-work-packages.update');

    Route::delete(
        '/construction-work-packages/{constructionWorkPackage}',
        [ConstructionWorkPackageController::class, 'destroy']
    )->name('construction-work-packages.destroy');
});

Route::middleware([
    'permission:construction_work_packages.view',
])->group(function (): void {

    Route::get(
        '/construction-work-packages',
        [ConstructionWorkPackageController::class, 'index']
    )->name('construction-work-packages.index');

    Route::get(
        '/construction-work-packages/{constructionWorkPackage}',
        [ConstructionWorkPackageController::class, 'show']
    )->name('construction-work-packages.show');
});

    Route::resource('contractors', ContractorController::class)
        ->middleware('permission:contractors.view');

    Route::resource('material-categories', MaterialCategoryController::class)
        ->middleware('permission:material_categories.view');

    Route::patch('/material-categories/{materialCategory}/toggle-status', [MaterialCategoryController::class, 'toggleStatus'])
        ->name('material-categories.toggle-status')
        ->middleware('permission:material_categories.view');

    Route::resource('materials', MaterialController::class)
        ->middleware('permission:materials.view');

    Route::patch('/materials/{material}/toggle-status', [MaterialController::class, 'toggleStatus'])
        ->name('materials.toggle-status')
        ->middleware('permission:materials.view');

    Route::resource('vendors', VendorController::class)
        ->middleware('permission:vendors.view');

    Route::patch('/vendors/{vendor}/toggle-status', [VendorController::class, 'toggleStatus'])
        ->name('vendors.toggle-status')
        ->middleware('permission:vendors.view');

    Route::resource('machinery-tools', MachineryToolController::class)
        ->middleware('permission:machinery_tools.view');

        Route::resource('machinery-equipment', MachineryEquipmentController::class)
            ->middleware('permission:machinery_tools.manage');

        /*
|--------------------------------------------------------------------------
| Machinery & Equipment Allocations / Transfers
|--------------------------------------------------------------------------
*/

Route::prefix('machinery-equipment-allocations')
    ->middleware('permission:machinery_tools.manage')
    ->name('machinery-equipment-allocations.')
    ->group(function () {

        Route::get(
            '/',
            [MachineryEquipmentAllocationController::class, 'index']
        )->name('index');

        Route::get(
            '/create',
            [MachineryEquipmentAllocationController::class, 'create']
        )->name('create');

        /*
         * AJAX endpoint used by the movement form.
         *
         * Keep this before /{machineryEquipmentAllocation}.
         */
        Route::get(
            '/equipment/{machineryEquipment}/availability',
            [
                MachineryEquipmentAllocationController::class,
                'equipmentAvailability',
            ]
        )->name('equipment-availability');

        Route::post(
            '/',
            [MachineryEquipmentAllocationController::class, 'store']
        )->name('store');

        Route::get(
            '/{machineryEquipmentAllocation}',
            [MachineryEquipmentAllocationController::class, 'show']
        )->name('show');

        Route::post(
            '/{machineryEquipmentAllocation}/dispatch',
            [MachineryEquipmentAllocationController::class, 'dispatch']
        )->name('dispatch');

        Route::post(
            '/{machineryEquipmentAllocation}/receive',
            [MachineryEquipmentAllocationController::class, 'receive']
        )->name('receive');

        Route::post(
            '/{machineryEquipmentAllocation}/cancel',
            [MachineryEquipmentAllocationController::class, 'cancel']
        )->name('cancel');
    });

    /*
|--------------------------------------------------------------------------
| Machinery & Equipment — Daily Usage
|--------------------------------------------------------------------------
*/

Route::prefix('machinery-daily-usages')
    ->name('machinery-daily-usages.')
    ->middleware('project.access')
    ->controller(MachineryDailyUsageController::class)
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | AJAX / Dynamic Data
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/project/{project}/equipment',
            'projectEquipment'
        )->name('project-equipment');

        Route::get(
            '/project/{project}/equipment/{machineryEquipment}',
            'equipmentDetails'
        )->name('equipment-details');

        Route::get(
            '/project/{project}/structure',
            'projectStructure'
        )->name('project-structure');

        Route::get(
            '/project/{project}/blocks/{block}/floors',
            'floors'
        )->name('floors');

        Route::get(
            '/project/{project}/floors/{floor}/units',
            'units'
        )->name('units');

        Route::get(
            '/project/{project}/units/{unit}/rooms',
            'rooms'
        )->name('rooms');

        Route::get(
            '/project/{project}/rooms/{room}/subspaces',
            'subspaces'
        )->name('subspaces');

        Route::get(
            '/project/{project}/work-done-items',
            'workDoneItems'
        )->name('work-done-items');

        /*
        |--------------------------------------------------------------------------
        | CRUD
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/',
            'index'
        )->name('index');

        Route::get(
            '/create',
            'create'
        )->name('create');

        Route::post(
            '/',
            'store'
        )->name('store');

        Route::get(
            '/{machineryDailyUsage}',
            'show'
        )->name('show');

        Route::get(
            '/{machineryDailyUsage}/edit',
            'edit'
        )->name('edit');

        Route::put(
            '/{machineryDailyUsage}',
            'update'
        )->name('update');

        Route::post(
            '/{machineryDailyUsage}/cancel',
            'cancel'
        )->name('cancel');
    });

    Route::post(
    'machinery-daily-usages/{machineryDailyUsage}/verify',
    [MachineryDailyUsageController::class, 'verify']
)->name('machinery-daily-usages.verify');

        Route::middleware([
    'permission:attendance_register.view',
])->group(function (): void {
    Route::get(
        '/labour-attendance-register',
        [LabourAttendanceRegisterController::class, 'index']
    )->name('labour-attendance-register.index');
});

Route::middleware([
    'permission:attendance_register.view',
])->group(function (): void {

    Route::get(
        '/labour-attendance-register',
        [LabourAttendanceRegisterController::class, 'index']
    )->name('labour-attendance-register.index');

    Route::get(
        '/labour-attendance-register/export/excel',
        [LabourAttendanceRegisterController::class, 'exportExcel']
    )
        ->middleware('permission:attendance_register.export')
        ->name('labour-attendance-register.export-excel');

    Route::get(
        '/labour-attendance-register/export/pdf',
        [LabourAttendanceRegisterController::class, 'exportPdf']
    )
        ->middleware('permission:attendance_register.export')
        ->name('labour-attendance-register.export-pdf');
});


    /*
    |--------------------------------------------------------------------------
    | Labour Categories & Labour Types
    |--------------------------------------------------------------------------
    */

    Route::get('/labour-categories', [LabourCategoryController::class, 'index'])
        ->name('labour-categories.index')
        ->middleware('permission:labour_types.view');

    Route::post('/labour-categories', [LabourCategoryController::class, 'store'])
        ->name('labour-categories.store')
        ->middleware('permission:labour_types.view');

    Route::get('/labour-categories/{labourCategory}/edit', [LabourCategoryController::class, 'edit'])
        ->name('labour-categories.edit')
        ->middleware('permission:labour_types.view');

    Route::put('/labour-categories/{labourCategory}', [LabourCategoryController::class, 'update'])
        ->name('labour-categories.update')
        ->middleware('permission:labour_types.view');

    Route::patch('/labour-categories/{labourCategory}/toggle-status', [LabourCategoryController::class, 'toggleStatus'])
        ->name('labour-categories.toggle-status')
        ->middleware('permission:labour_types.view');

    Route::resource('labour-types', LabourTypeController::class)
        ->middleware('permission:labour_types.view');

    Route::post('/labour-types/{labourType}/toggle', [LabourTypeController::class, 'toggle'])
        ->name('labour-types.toggle')
        ->middleware('permission:labour_types.view');

        Route::resource('contractor-service-categories', ContractorServiceCategoryController::class)
    ->middleware('permission:contractors.view');

    /*
|--------------------------------------------------------------------------
| Attendance Status Master
|--------------------------------------------------------------------------
*/

Route::resource('attendance-statuses', AttendanceStatusController::class)
    ->middleware('permission:labour_master_data.view');

Route::patch(
    '/attendance-statuses/{attendanceStatus}/toggle-status',
    [AttendanceStatusController::class, 'toggleStatus']
)
    ->name('attendance-statuses.toggle-status')
    ->middleware('permission:labour_master_data.manage');

    /*
|--------------------------------------------------------------------------
| Labour Attendance
|--------------------------------------------------------------------------
*/

Route::get(
    '/labour-attendances',
    [LabourAttendanceController::class, 'index']
)
    ->name('labour-attendances.index')
    ->middleware('permission:labour_attendances.view');

Route::get(
    '/labour-attendances/create',
    [LabourAttendanceController::class, 'create']
)
    ->name('labour-attendances.create')
    ->middleware('permission:labour_attendances.create');

Route::post(
    '/labour-attendances',
    [LabourAttendanceController::class, 'store']
)
    ->name('labour-attendances.store')
    ->middleware('permission:labour_attendances.create');

Route::get(
    '/labour-attendances/{labourAttendance}',
    [LabourAttendanceController::class, 'show']
)
    ->name('labour-attendances.show')
    ->middleware('permission:labour_attendances.view');

Route::get(
    '/labour-attendances/{labourAttendance}/edit',
    [LabourAttendanceController::class, 'edit']
)
    ->name('labour-attendances.edit')
    ->middleware('permission:labour_attendances.edit');

Route::put(
    '/labour-attendances/{labourAttendance}',
    [LabourAttendanceController::class, 'update']
)
    ->name('labour-attendances.update')
    ->middleware('permission:labour_attendances.edit');

Route::patch(
    '/labour-attendances/{labourAttendance}/submit',
    [LabourAttendanceController::class, 'submit']
)
    ->name('labour-attendances.submit')
    ->middleware('permission:labour_attendances.submit');

Route::patch(
    '/labour-attendances/{labourAttendance}/approve',
    [LabourAttendanceController::class, 'approve']
)
    ->name('labour-attendances.approve')
    ->middleware('permission:labour_attendances.approve');

Route::patch(
    '/labour-attendances/{labourAttendance}/reject',
    [LabourAttendanceController::class, 'reject']
)
    ->name('labour-attendances.reject')
    ->middleware('permission:labour_attendances.reject');

Route::patch(
    '/labour-attendances/{labourAttendance}/toggle-status',
    [LabourAttendanceController::class, 'toggleStatus']
)
    ->name('labour-attendances.toggle-status')
    ->middleware('permission:labour_attendances.toggle_status');

    Route::patch(
    '/labour-attendances/{labourAttendance}/reopen',
    [LabourAttendanceController::class, 'reopen']
)
->name('labour-attendances.reopen')
->middleware('permission:labour_attendances.reopen');

/*
|--------------------------------------------------------------------------
| Labour Attendance Corrections
|--------------------------------------------------------------------------
*/

Route::get(
    '/labour-attendance-corrections',
    [LabourAttendanceCorrectionController::class, 'index']
)
    ->name('labour-attendance-corrections.index')
    ->middleware('permission:labour_attendances.view');

    /*
|--------------------------------------------------------------------------
| Attendance Corrections
|--------------------------------------------------------------------------
*/

Route::middleware([
    'permission:attendance_corrections.view'
])->group(function () {

    Route::resource(
        'attendance-corrections',
        AttendanceCorrectionController::class
    );

    Route::post(
        'attendance-corrections/{attendanceCorrection}/submit',
        [AttendanceCorrectionController::class, 'submit']
    )->name('attendance-corrections.submit');

    Route::post(
        'attendance-corrections/{attendanceCorrection}/approve',
        [AttendanceCorrectionController::class, 'approve']
    )->name('attendance-corrections.approve');

    Route::post(
        'attendance-corrections/{attendanceCorrection}/reject',
        [AttendanceCorrectionController::class, 'reject']
    )->name('attendance-corrections.reject');

    Route::post(
        'attendance-corrections/{attendanceCorrection}/apply',
        [AttendanceCorrectionController::class, 'apply']
    )->name('attendance-corrections.apply');
});

/*
|--------------------------------------------------------------------------
| Labour Attendance AJAX
|--------------------------------------------------------------------------
*/

Route::get(
    '/ajax/projects/{project}/labours',
    [LabourAttendanceController::class, 'projectLabours']
)
    ->name('ajax.projects.labours')
    ->middleware('permission:labour_attendances.view');

Route::get(
    '/ajax/attendance-statuses',
    [LabourAttendanceController::class, 'attendanceStatuses']
)
    ->name('ajax.attendance-statuses')
    ->middleware('permission:labour_attendances.view');

    /*
    ---------------------
    WAGES CALCULATION
    ----------------------
     */

    Route::middleware([
    'permission:weekly_wage_sheets.view',
])->group(function (): void {

    Route::get(
        '/weekly-wage-sheets',
        [WeeklyWageSheetController::class, 'index']
    )->name('weekly-wage-sheets.index');

    Route::get(
        '/weekly-wage-sheets/create',
        [WeeklyWageSheetController::class, 'create']
    )
        ->middleware('permission:weekly_wage_sheets.create')
        ->name('weekly-wage-sheets.create');

    Route::post(
        '/weekly-wage-sheets',
        [WeeklyWageSheetController::class, 'store']
    )
        ->middleware('permission:weekly_wage_sheets.create')
        ->name('weekly-wage-sheets.store');

    Route::get(
        '/weekly-wage-sheets/{weeklyWageSheet}',
        [WeeklyWageSheetController::class, 'show']
    )->name('weekly-wage-sheets.show');

    Route::post(
        '/weekly-wage-sheets/{weeklyWageSheet}/generate',
        [WeeklyWageSheetController::class, 'generate']
    )
        ->middleware('permission:weekly_wage_sheets.calculate')
        ->name('weekly-wage-sheets.generate');

    Route::put(
        '/weekly-wage-sheets/{weeklyWageSheet}/adjustments',
        [WeeklyWageSheetController::class, 'updateAdjustments']
    )
        ->middleware('permission:weekly_wage_sheets.manage_adjustments')
        ->name('weekly-wage-sheets.adjustments.update');

    Route::post(
        '/weekly-wage-sheets/{weeklyWageSheet}/charges',
        [WeeklyWageSheetController::class, 'storeCharge']
    )
        ->middleware('permission:weekly_wage_sheets.manage_charges')
        ->name('weekly-wage-sheets.charges.store');

    Route::delete(
        '/weekly-wage-sheets/{weeklyWageSheet}/charges/{charge}',
        [WeeklyWageSheetController::class, 'destroyCharge']
    )
        ->middleware('permission:weekly_wage_sheets.manage_charges')
        ->name('weekly-wage-sheets.charges.destroy');

    Route::post(
        '/weekly-wage-sheets/{weeklyWageSheet}/submit',
        [WeeklyWageSheetController::class, 'submit']
    )
        ->middleware('permission:weekly_wage_sheets.submit')
        ->name('weekly-wage-sheets.submit');

    Route::post(
        '/weekly-wage-sheets/{weeklyWageSheet}/approve',
        [WeeklyWageSheetController::class, 'approve']
    )
        ->middleware('permission:weekly_wage_sheets.approve')
        ->name('weekly-wage-sheets.approve');

    Route::post(
        '/weekly-wage-sheets/{weeklyWageSheet}/reject',
        [WeeklyWageSheetController::class, 'reject']
    )
        ->middleware('permission:weekly_wage_sheets.reject')
        ->name('weekly-wage-sheets.reject');
});

Route::get(
    '/weekly-wage-sheets/{weeklyWageSheet}/export/excel',
    [WeeklyWageSheetController::class, 'exportExcel']
)
    ->middleware('permission:weekly_wage_sheets.export')
    ->name('weekly-wage-sheets.export-excel');

Route::get(
    '/weekly-wage-sheets/{weeklyWageSheet}/export/pdf',
    [WeeklyWageSheetController::class, 'exportPdf']
)
    ->middleware('permission:weekly_wage_sheets.export')
    ->name('weekly-wage-sheets.export-pdf');

/*
|--------------------------------------------------------------------------
| Weekly Labour Payment Register
|--------------------------------------------------------------------------
*/

Route::middleware([
    'permission:weekly_labour_payments.view',
])->group(function (): void {

    Route::get('/weekly-labour-payments', [WeeklyLabourPaymentController::class, 'index'])
        ->name('weekly-labour-payments.index');

    Route::get('/weekly-labour-payments/create', [WeeklyLabourPaymentController::class, 'create'])
        ->middleware('permission:weekly_labour_payments.create')
        ->name('weekly-labour-payments.create');

    Route::post('/weekly-labour-payments', [WeeklyLabourPaymentController::class, 'store'])
        ->middleware('permission:weekly_labour_payments.create')
        ->name('weekly-labour-payments.store');

    Route::get('/weekly-labour-payments/{weeklyLabourPayment}', [WeeklyLabourPaymentController::class, 'show'])
        ->name('weekly-labour-payments.show');

    Route::post('/weekly-labour-payments/{weeklyLabourPayment}/generate', [WeeklyLabourPaymentController::class, 'generate'])
        ->middleware('permission:weekly_labour_payments.calculate')
        ->name('weekly-labour-payments.generate');

    Route::put('/weekly-labour-payments/{weeklyLabourPayment}/adjustments', [WeeklyLabourPaymentController::class, 'updateAdjustments'])
        ->middleware('permission:weekly_labour_payments.manage_adjustments')
        ->name('weekly-labour-payments.adjustments.update');

    Route::post('/weekly-labour-payments/{weeklyLabourPayment}/submit', [WeeklyLabourPaymentController::class, 'submit'])
        ->middleware('permission:weekly_labour_payments.submit')
        ->name('weekly-labour-payments.submit');

    Route::post('/weekly-labour-payments/{weeklyLabourPayment}/approve', [WeeklyLabourPaymentController::class, 'approve'])
        ->middleware('permission:weekly_labour_payments.approve')
        ->name('weekly-labour-payments.approve');

    Route::post('/weekly-labour-payments/{weeklyLabourPayment}/reject', [WeeklyLabourPaymentController::class, 'reject'])
        ->middleware('permission:weekly_labour_payments.reject')
        ->name('weekly-labour-payments.reject');

    Route::post('/weekly-labour-payments/{weeklyLabourPayment}/mark-paid', [WeeklyLabourPaymentController::class, 'markPaid'])
        ->middleware('permission:weekly_labour_payments.mark_paid')
        ->name('weekly-labour-payments.mark-paid');

    Route::get('/weekly-labour-payments/{weeklyLabourPayment}/export/pdf', [WeeklyLabourPaymentController::class, 'exportPdf'])
        ->middleware('permission:weekly_labour_payments.export')
        ->name('weekly-labour-payments.export-pdf');
});

    /*
|--------------------------------------------------------------------------
| Gender Master
|--------------------------------------------------------------------------
*/

Route::resource('genders', GenderController::class)
    ->except(['destroy'])
    ->middleware('permission:labour_master_data.view');

Route::patch(
    '/genders/{gender}/toggle-status',
    [GenderController::class, 'toggleStatus']
)
    ->name('genders.toggle-status')
    ->middleware('permission:labour_master_data.manage');

    /*
|--------------------------------------------------------------------------
| Manpower Source Master
|--------------------------------------------------------------------------
*/

Route::resource('manpower-sources', ManpowerSourceController::class)
    ->except(['destroy'])
    ->middleware('permission:labour_master_data.view');

Route::patch(
    '/manpower-sources/{manpowerSource}/toggle-status',
    [ManpowerSourceController::class, 'toggleStatus']
)
    ->name('manpower-sources.toggle-status')
    ->middleware('permission:labour_master_data.manage');

    /*
|--------------------------------------------------------------------------
| Skill Category Master
|--------------------------------------------------------------------------
*/

Route::resource('skill-categories', SkillCategoryController::class)
    ->except(['destroy'])
    ->middleware('permission:labour_master_data.view');

Route::patch(
    '/skill-categories/{skillCategory}/toggle-status',
    [SkillCategoryController::class, 'toggleStatus']
)
    ->name('skill-categories.toggle-status')
    ->middleware('permission:labour_master_data.manage');

    /*
|--------------------------------------------------------------------------
| Designation Role Master
|--------------------------------------------------------------------------
*/

Route::resource('designation-roles', DesignationRoleController::class)
    ->except(['destroy'])
    ->middleware('permission:labour_master_data.view');

Route::patch(
    '/designation-roles/{designationRole}/toggle-status',
    [DesignationRoleController::class, 'toggleStatus']
)
    ->name('designation-roles.toggle-status')
    ->middleware('permission:labour_master_data.manage');

    /*
|--------------------------------------------------------------------------
| Working Status Master
|--------------------------------------------------------------------------
*/

Route::resource('working-statuses', WorkingStatusController::class)
    ->except(['destroy'])
    ->middleware('permission:labour_master_data.view');

Route::patch(
    '/working-statuses/{workingStatus}/toggle-status',
    [WorkingStatusController::class, 'toggleStatus']
)
    ->name('working-statuses.toggle-status')
    ->middleware('permission:labour_master_data.manage');

    /*
|--------------------------------------------------------------------------
| Shift Master
|--------------------------------------------------------------------------
*/

Route::resource('shifts', ShiftController::class)
    ->except(['destroy'])
    ->middleware('permission:labour_master_data.view');

Route::patch(
    '/shifts/{shift}/toggle-status',
    [ShiftController::class, 'toggleStatus']
)
    ->name('shifts.toggle-status')
    ->middleware('permission:labour_master_data.manage');

    /*
|--------------------------------------------------------------------------
| Labour Master
|--------------------------------------------------------------------------
*/

Route::get('/labours', [LabourController::class, 'index'])
    ->name('labours.index')
    ->middleware('permission:labour_masters.view');

Route::get('/labours/create', [LabourController::class, 'create'])
    ->name('labours.create')
    ->middleware('permission:labour_masters.create');

Route::post('/labours', [LabourController::class, 'store'])
    ->name('labours.store')
    ->middleware('permission:labour_masters.create');

Route::get('/labours/{labour}', [LabourController::class, 'show'])
    ->name('labours.show')
    ->middleware('permission:labour_masters.view');

Route::get('/labours/{labour}/edit', [LabourController::class, 'edit'])
    ->name('labours.edit')
    ->middleware('permission:labour_masters.edit');

Route::put('/labours/{labour}', [LabourController::class, 'update'])
    ->name('labours.update')
    ->middleware('permission:labour_masters.edit');

Route::patch('/labours/{labour}/toggle-status', [LabourController::class, 'toggleStatus'])
    ->name('labours.toggle-status')
    ->middleware('permission:labour_masters.toggle_status');

/*
|--------------------------------------------------------------------------
| Labour Master AJAX
|--------------------------------------------------------------------------
*/

Route::get(
    '/ajax/labour-categories/{labourCategory}/labour-types',
    [LabourController::class, 'labourTypes']
)
    ->name('ajax.labour-category.labour-types')
    ->middleware('permission:labour_masters.view');

Route::get(
    '/ajax/designation-roles',
    [LabourController::class, 'designationRoles']
)
    ->name('ajax.designation-roles')
    ->middleware('permission:labour_masters.view');

    /*
|--------------------------------------------------------------------------
| Brand Segment Master
|--------------------------------------------------------------------------
|
| Reusable commercial classification for Brand identities.
| Brand Segment does not restrict Product applicability.
| Actual Product ↔ Brand applicability is managed separately through
| material_product_brand.
|
*/

Route::get('/brand-segments', [BrandSegmentController::class, 'index'])
    ->name('brand-segments.index')
    ->middleware('permission:materials.view');

Route::get('/brand-segments/create', [BrandSegmentController::class, 'create'])
    ->name('brand-segments.create')
    ->middleware('permission:materials.manage');

Route::post('/brand-segments', [BrandSegmentController::class, 'store'])
    ->name('brand-segments.store')
    ->middleware('permission:materials.manage');

Route::get('/brand-segments/{brandSegment}/edit', [BrandSegmentController::class, 'edit'])
    ->name('brand-segments.edit')
    ->middleware('permission:materials.manage');

Route::put('/brand-segments/{brandSegment}', [BrandSegmentController::class, 'update'])
    ->name('brand-segments.update')
    ->middleware('permission:materials.manage');

Route::patch(
    '/brand-segments/{brandSegment}/toggle-status',
    [BrandSegmentController::class, 'toggleStatus']
)
    ->name('brand-segments.toggle-status')
    ->middleware('permission:materials.manage');

    /*
    |--------------------------------------------------------------------------
    | Unit & Brand Masters
    |--------------------------------------------------------------------------
    */

    Route::get('/unit-masters', [UnitMasterController::class, 'index'])
        ->name('unit-masters.index')
        ->middleware('permission:materials.view');

    Route::post('/unit-masters', [UnitMasterController::class, 'store'])
        ->name('unit-masters.store')
        ->middleware('permission:materials.view');

    Route::get('/unit-masters/{unitMaster}/edit', [UnitMasterController::class, 'edit'])
        ->name('unit-masters.edit')
        ->middleware('permission:materials.view');

    Route::put('/unit-masters/{unitMaster}', [UnitMasterController::class, 'update'])
        ->name('unit-masters.update')
        ->middleware('permission:materials.view');

    Route::patch('/unit-masters/{unitMaster}/toggle-status', [UnitMasterController::class, 'toggleStatus'])
        ->name('unit-masters.toggle-status')
        ->middleware('permission:materials.view');

    /*
|--------------------------------------------------------------------------
| Brand Masters
|--------------------------------------------------------------------------
|
| Brand Master supports canonical Product ↔ Brand relationships.
|
| View permission:
|   - Browse Brand Master
|
| Manage permission:
|   - Create brands
|   - Edit brands
|   - Activate/deactivate brands
|   - Manage Product ↔ Brand assignments
|
*/

Route::get('/brand-masters', [BrandMasterController::class, 'index'])
    ->name('brand-masters.index')
    ->middleware('permission:materials.view');

Route::get('/brand-masters/create', [BrandMasterController::class, 'create'])
    ->name('brand-masters.create')
    ->middleware('permission:materials.manage');

Route::post('/brand-masters', [BrandMasterController::class, 'store'])
    ->name('brand-masters.store')
    ->middleware('permission:materials.manage');

Route::get('/brand-masters/{brandMaster}/edit', [BrandMasterController::class, 'edit'])
    ->name('brand-masters.edit')
    ->middleware('permission:materials.manage');

Route::put('/brand-masters/{brandMaster}', [BrandMasterController::class, 'update'])
    ->name('brand-masters.update')
    ->middleware('permission:materials.manage');

Route::patch('/brand-masters/{brandMaster}/toggle-status', [BrandMasterController::class, 'toggleStatus'])
    ->name('brand-masters.toggle-status')
    ->middleware('permission:materials.manage');


    Route::post('/brand-masters/{brandMaster}/products', [BrandMasterController::class, 'storeProductMapping'])
    ->name('brand-masters.products.store')
    ->middleware('permission:materials.manage');

Route::put('/brand-masters/{brandMaster}/products/{materialProductBrand}', [BrandMasterController::class, 'updateProductMapping'])
    ->name('brand-masters.products.update')
    ->middleware('permission:materials.manage');

Route::patch('/brand-masters/{brandMaster}/products/{materialProductBrand}/toggle-status', [BrandMasterController::class, 'toggleProductMapping'])
    ->name('brand-masters.products.toggle-status')
    ->middleware('permission:materials.manage');


    /*
    |--------------------------------------------------------------------------
    | Activity Mapping
    |--------------------------------------------------------------------------
    */

    Route::get('/activity-mappings', [ActivityMappingController::class, 'index'])
        ->name('activity-mappings.index')
        ->middleware('permission:activity_mappings.view');

    Route::get('/activity-mappings/create', [ActivityMappingController::class, 'create'])
        ->name('activity-mappings.create')
        ->middleware('permission:activity_mappings.manage');

    Route::post('/activity-mappings', [ActivityMappingController::class, 'store'])
        ->name('activity-mappings.store')
        ->middleware('permission:activity_mappings.manage');

    Route::post('/activity-mappings/import', [ActivityMappingController::class, 'import'])
        ->name('activity-mappings.import')
        ->middleware('permission:activity_mappings.manage');

    Route::get('/activity-mappings/{activityMapping}/edit', [ActivityMappingController::class, 'edit'])
        ->name('activity-mappings.edit')
        ->middleware('permission:activity_mappings.manage');

    Route::put('/activity-mappings/{activityMapping}', [ActivityMappingController::class, 'update'])
        ->name('activity-mappings.update')
        ->middleware('permission:activity_mappings.manage');


    /*
    |--------------------------------------------------------------------------
    | DPR
    |--------------------------------------------------------------------------
    */

    Route::get(
    '/dprs/execution-data',
    [DprController::class, 'executionData']
)->name('dprs.execution-data');



    /* ROUTE SECTION: DPR — DAILY PROGRESS REPORTS */
Route::resource('dprs', DprController::class)
        ->middleware('permission:dpr.view');

    Route::post('/dprs/{dpr}/release/{type}/{record}', [DprController::class, 'release'])
        ->name('dprs.release')
        ->whereNumber('record')
        ->middleware('permission:dpr.view');

    Route::get('/dprs/{id}/pdf', [DprController::class, 'downloadPdf'])
        ->name('dprs.pdf')
        ->middleware('permission:dpr.view');

    Route::get('/pmo/dprs', [DprController::class, 'pmoQueue'])
        ->name('pmo.dprs')
        ->middleware('permission:dpr_reviews.view');

    Route::post('/dprs/{id}/approve', [DprController::class, 'approve'])
        ->name('dprs.approve')
        ->middleware('permission:dpr_reviews.approve');

    Route::post('/dprs/{id}/reject', [DprController::class, 'reject'])
        ->name('dprs.reject')
        ->middleware('permission:dpr_reviews.reject');

        

        /*
|--------------------------------------------------------------------------
| DPR Attendance AJAX
|--------------------------------------------------------------------------
*/

Route::get(
    '/ajax/dprs/labour-attendance',
    [DprController::class, 'labourAttendance']
)
    ->name('ajax.dprs.labour-attendance')
    ->middleware('permission:dpr.view');


    /*
    |--------------------------------------------------------------------------
    | Location AJAX
    |--------------------------------------------------------------------------
    */

    Route::get('/location/floors/{block}', [DprController::class, 'getFloors'])
        ->name('location.floors');

    Route::get('/location/units/{floor}', [DprController::class, 'getUnits'])
        ->name('location.units');

    Route::get('/location/rooms/{unit}', [DprController::class, 'getRooms'])
        ->name('location.rooms');

    Route::get('/location/subspaces/{room}', [DprController::class, 'getSubspaces'])
        ->name('location.subspaces');


    /*
    |--------------------------------------------------------------------------
    | Project Locations
    |--------------------------------------------------------------------------
    */

    Route::get('/project-locations', [ProjectLocationController::class, 'index'])
        ->name('project-locations.index')
        ->middleware('permission:location_masters.view');

    Route::post('/project-locations/blocks', [ProjectLocationController::class, 'storeBlock'])
        ->name('project-locations.blocks.store')
        ->middleware('permission:location_masters.manage');

    Route::post('/project-locations/floors', [ProjectLocationController::class, 'storeFloor'])
        ->name('project-locations.floors.store')
        ->middleware('permission:location_masters.manage');

    Route::post('/project-locations/units', [ProjectLocationController::class, 'storeUnit'])
        ->name('project-locations.units.store')
        ->middleware('permission:location_masters.manage');

    Route::post('/project-locations/rooms', [ProjectLocationController::class, 'storeRoom'])
        ->name('project-locations.rooms.store')
        ->middleware('permission:location_masters.manage');

    Route::post('/project-locations/subspaces', [ProjectLocationController::class, 'storeSubspace'])
        ->name('project-locations.subspaces.store')
        ->middleware('permission:location_masters.manage');

    Route::get('/project-locations/blocks/{projectBlock}/edit', [ProjectLocationController::class, 'editBlock'])
        ->name('project-locations.blocks.edit')
        ->middleware('permission:location_masters.manage');

    Route::put('/project-locations/blocks/{projectBlock}', [ProjectLocationController::class, 'updateBlock'])
        ->name('project-locations.blocks.update')
        ->middleware('permission:location_masters.manage');

    Route::patch('/project-locations/blocks/{projectBlock}/toggle-status', [ProjectLocationController::class, 'toggleBlockStatus'])
        ->name('project-locations.blocks.toggle-status')
        ->middleware('permission:location_masters.manage');

    Route::get('/project-locations/floors/{projectFloor}/edit', [ProjectLocationController::class, 'editFloor'])
        ->name('project-locations.floors.edit')
        ->middleware('permission:location_masters.manage');

    Route::put('/project-locations/floors/{projectFloor}', [ProjectLocationController::class, 'updateFloor'])
        ->name('project-locations.floors.update')
        ->middleware('permission:location_masters.manage');

    Route::patch('/project-locations/floors/{projectFloor}/toggle-status', [ProjectLocationController::class, 'toggleFloorStatus'])
        ->name('project-locations.floors.toggle-status')
        ->middleware('permission:location_masters.manage');

    Route::get('/project-locations/units/{projectUnit}/edit', [ProjectLocationController::class, 'editUnit'])
        ->name('project-locations.units.edit')
        ->middleware('permission:location_masters.manage');

    Route::put('/project-locations/units/{projectUnit}', [ProjectLocationController::class, 'updateUnit'])
        ->name('project-locations.units.update')
        ->middleware('permission:location_masters.manage');

    Route::patch('/project-locations/units/{projectUnit}/toggle-status', [ProjectLocationController::class, 'toggleUnitStatus'])
        ->name('project-locations.units.toggle-status')
        ->middleware('permission:location_masters.manage');

    Route::get('/project-locations/rooms/{projectRoom}/edit', [ProjectLocationController::class, 'editRoom'])
        ->name('project-locations.rooms.edit')
        ->middleware('permission:location_masters.manage');

    Route::put('/project-locations/rooms/{projectRoom}', [ProjectLocationController::class, 'updateRoom'])
        ->name('project-locations.rooms.update')
        ->middleware('permission:location_masters.manage');

    Route::patch('/project-locations/rooms/{projectRoom}/toggle-status', [ProjectLocationController::class, 'toggleRoomStatus'])
        ->name('project-locations.rooms.toggle-status')
        ->middleware('permission:location_masters.manage');

    Route::get('/project-locations/subspaces/{projectSubspace}/edit', [ProjectLocationController::class, 'editSubspace'])
        ->name('project-locations.subspaces.edit')
        ->middleware('permission:location_masters.manage');

    Route::put('/project-locations/subspaces/{projectSubspace}', [ProjectLocationController::class, 'updateSubspace'])
        ->name('project-locations.subspaces.update')
        ->middleware('permission:location_masters.manage');

    Route::patch('/project-locations/subspaces/{projectSubspace}/toggle-status', [ProjectLocationController::class, 'toggleSubspaceStatus'])
        ->name('project-locations.subspaces.toggle-status')
        ->middleware('permission:location_masters.manage');



    /* Project Structure Masters */
    Route::get('/project-structure-masters', [ProjectStructureMasterController::class, 'index'])->name('project-structure-masters.index')->middleware('permission:location_masters.view');
    Route::post('/project-structure-masters/{master}', [ProjectStructureMasterController::class, 'store'])->name('project-structure-masters.store')->middleware('permission:location_masters.manage');
    Route::put('/project-structure-masters/{master}/{id}', [ProjectStructureMasterController::class, 'update'])->name('project-structure-masters.update')->middleware('permission:location_masters.manage');
    Route::patch('/project-structure-masters/{master}/{id}/toggle-status', [ProjectStructureMasterController::class, 'toggle'])->name('project-structure-masters.toggle')->middleware('permission:location_masters.manage');

    /*
    |--------------------------------------------------------------------------
    | Location Masters
    |--------------------------------------------------------------------------
    */

    Route::get('/location-masters', [LocationMasterController::class, 'index'])
        ->name('location-masters.index')
        ->middleware('permission:location_masters.view');

    Route::get('/location-block-masters', [LocationBlockMasterController::class, 'index'])
        ->name('location-block-masters.index')
        ->middleware('permission:location_masters.view');

    Route::post('/location-block-masters', [LocationBlockMasterController::class, 'store'])
        ->name('location-block-masters.store')
        ->middleware('permission:location_masters.manage');

    Route::get('/location-block-masters/{locationBlockMaster}/edit', [LocationBlockMasterController::class, 'edit'])
        ->name('location-block-masters.edit')
        ->middleware('permission:location_masters.manage');

    Route::put('/location-block-masters/{locationBlockMaster}', [LocationBlockMasterController::class, 'update'])
        ->name('location-block-masters.update')
        ->middleware('permission:location_masters.manage');

    Route::patch('/location-block-masters/{locationBlockMaster}/toggle-status', [LocationBlockMasterController::class, 'toggleStatus'])
        ->name('location-block-masters.toggle-status')
        ->middleware('permission:location_masters.manage');

    Route::get('/location-floor-masters', [LocationFloorMasterController::class, 'index'])
        ->name('location-floor-masters.index')
        ->middleware('permission:location_masters.view');

    Route::post('/location-floor-masters', [LocationFloorMasterController::class, 'store'])
        ->name('location-floor-masters.store')
        ->middleware('permission:location_masters.manage');

    Route::get('/location-floor-masters/{locationFloorMaster}/edit', [LocationFloorMasterController::class, 'edit'])
        ->name('location-floor-masters.edit')
        ->middleware('permission:location_masters.manage');

    Route::put('/location-floor-masters/{locationFloorMaster}', [LocationFloorMasterController::class, 'update'])
        ->name('location-floor-masters.update')
        ->middleware('permission:location_masters.manage');

    Route::patch('/location-floor-masters/{locationFloorMaster}/toggle-status', [LocationFloorMasterController::class, 'toggleStatus'])
        ->name('location-floor-masters.toggle-status')
        ->middleware('permission:location_masters.manage');

    Route::get('/location-unit-masters', [LocationUnitMasterController::class, 'index'])
        ->name('location-unit-masters.index')
        ->middleware('permission:location_masters.view');

    Route::post('/location-unit-masters', [LocationUnitMasterController::class, 'store'])
        ->name('location-unit-masters.store')
        ->middleware('permission:location_masters.manage');

    Route::get('/location-unit-masters/{locationUnitMaster}/edit', [LocationUnitMasterController::class, 'edit'])
        ->name('location-unit-masters.edit')
        ->middleware('permission:location_masters.manage');

    Route::put('/location-unit-masters/{locationUnitMaster}', [LocationUnitMasterController::class, 'update'])
        ->name('location-unit-masters.update')
        ->middleware('permission:location_masters.manage');

    Route::patch('/location-unit-masters/{locationUnitMaster}/toggle-status', [LocationUnitMasterController::class, 'toggleStatus'])
        ->name('location-unit-masters.toggle-status')
        ->middleware('permission:location_masters.manage');

    Route::get('/location-room-masters', [LocationRoomMasterController::class, 'index'])
        ->name('location-room-masters.index')
        ->middleware('permission:location_masters.view');

    Route::post('/location-room-masters', [LocationRoomMasterController::class, 'store'])
        ->name('location-room-masters.store')
        ->middleware('permission:location_masters.manage');

    Route::get('/location-room-masters/{locationRoomMaster}/edit', [LocationRoomMasterController::class, 'edit'])
        ->name('location-room-masters.edit')
        ->middleware('permission:location_masters.manage');

    Route::put('/location-room-masters/{locationRoomMaster}', [LocationRoomMasterController::class, 'update'])
        ->name('location-room-masters.update')
        ->middleware('permission:location_masters.manage');

    Route::patch('/location-room-masters/{locationRoomMaster}/toggle-status', [LocationRoomMasterController::class, 'toggleStatus'])
        ->name('location-room-masters.toggle-status')
        ->middleware('permission:location_masters.manage');

    Route::get('/location-subspace-masters', [LocationSubspaceMasterController::class, 'index'])
        ->name('location-subspace-masters.index')
        ->middleware('permission:location_masters.view');

    Route::post('/location-subspace-masters', [LocationSubspaceMasterController::class, 'store'])
        ->name('location-subspace-masters.store')
        ->middleware('permission:location_masters.manage');

    Route::get('/location-subspace-masters/{locationSubspaceMaster}/edit', [LocationSubspaceMasterController::class, 'edit'])
        ->name('location-subspace-masters.edit')
        ->middleware('permission:location_masters.manage');

    Route::put('/location-subspace-masters/{locationSubspaceMaster}', [LocationSubspaceMasterController::class, 'update'])
        ->name('location-subspace-masters.update')
        ->middleware('permission:location_masters.manage');

    Route::patch('/location-subspace-masters/{locationSubspaceMaster}/toggle-status', [LocationSubspaceMasterController::class, 'toggleStatus'])
        ->name('location-subspace-masters.toggle-status')
        ->middleware('permission:location_masters.manage');

        Route::get('/project-locations/{project}/wizard', [ProjectLocationController::class, 'wizard'])
    ->name('project-locations.wizard')
    ->middleware('permission:location_masters.manage');

Route::post('/project-locations/{project}/wizard/generate', [ProjectLocationController::class, 'generateWizard'])
    ->name('project-locations.wizard.generate')
    ->middleware('permission:location_masters.manage');

    Route::patch('/project-locations/floors/{projectFloor}/convert-usage', [ProjectLocationController::class, 'convertFloorUsage'])
    ->name('project-locations.floors.convert-usage')
    ->middleware('permission:location_masters.manage');


    /*
    |--------------------------------------------------------------------------
    | Labour Reports
    |--------------------------------------------------------------------------
    */

    Route::resource('labour-reports', LabourReportController::class)
        ->middleware('permission:labour_reports.view');

    Route::patch('/labour-reports/{labourReport}/submit', [LabourReportController::class, 'submit'])
        ->name('labour-reports.submit')
        ->middleware('permission:labour_reports.create');

    Route::patch('/labour-reports/{labourReport}/approve', [LabourReportController::class, 'approve'])
        ->name('labour-reports.approve')
        ->middleware('permission:labour_reports.approve');


    /*
    |--------------------------------------------------------------------------
    | Materials
    |--------------------------------------------------------------------------
    */

    /* ROUTE SECTION: MATERIALS — RECEIPTS AND INVENTORY */
Route::resource('material-received', MaterialReceivedController::class)
        ->parameters(['material-received' => 'materialReceived'])
        ->middlewareFor(['index', 'show'], 'permission:material_received.view')
        ->middlewareFor(['create', 'store'], 'permission:material_received.create')
        ->middlewareFor(['edit', 'update', 'destroy'], 'permission:material_received.create|material_received.edit');

    Route::patch('/material-received/{materialReceived}/submit', [MaterialReceivedController::class, 'submit'])
        ->name('material-received.submit')
        ->middleware('permission:material_received.create');

    Route::patch('/material-received/{materialReceived}/send-back', [MaterialReceivedController::class, 'sendBack'])
        ->name('material-received.send-back')
        ->middleware('permission:material_received.approve');

    Route::patch('/material-received/{materialReceived}/approve', [MaterialReceivedController::class, 'approve'])
        ->name('material-received.approve')
        ->middleware('permission:material_received.approve');

        Route::get(
    '/material-consumed/project-inventory/{project}',
    [MaterialConsumedController::class, 'projectInventory']
)
    ->name('material-consumed.project-inventory')
    ->middleware('permission:material_consumed.create|material_consumed.edit');

    Route::resource('material-consumed', MaterialConsumedController::class)
        ->middlewareFor(['index', 'show'], 'permission:material_consumed.view')
        ->middlewareFor(['create', 'store'], 'permission:material_consumed.create')
        ->middlewareFor(['edit', 'update', 'destroy'], 'permission:material_consumed.create|material_consumed.edit');

    Route::patch('/material-consumed/{materialConsumed}/submit', [MaterialConsumedController::class, 'submit'])
        ->name('material-consumed.submit')
        ->middleware('permission:material_consumed.create');

    Route::patch('/material-consumed/{materialConsumed}/send-back', [MaterialConsumedController::class, 'sendBack'])
        ->name('material-consumed.send-back')
        ->middleware('permission:material_consumed.approve');

    Route::patch('/material-consumed/{materialConsumed}/approve', [MaterialConsumedController::class, 'approve'])
        ->name('material-consumed.approve')
        ->middleware('permission:material_consumed.approve');

    Route::resource('material-requirements', MaterialRequirementController::class)
        ->middleware('permission:material_required.view');

    Route::patch('/material-requirements/{materialRequirement}/submit', [MaterialRequirementController::class, 'submit'])
        ->name('material-requirements.submit')
        ->middleware('permission:material_required.create');

    Route::patch('/material-requirements/{materialRequirement}/approve', [MaterialRequirementController::class, 'approve'])
        ->name('material-requirements.approve')
        ->middleware('permission:material_required.approve');

    // Who may cancel depends on the status: see MaterialRequirementCancellation::allowed().
    Route::patch('/material-requirements/{materialRequirement}/cancel', [MaterialRequirementController::class, 'cancel'])
        ->name('material-requirements.cancel')
        ->middleware('permission:material_required.view');

    Route::get('/stock-register', [StockRegisterController::class, 'index'])
        ->name('stock-register.index')
        ->middleware('permission:material_ledger.view');

    Route::get('/material-ledger', [MaterialLedgerController::class, 'index'])
        ->name('material-ledger.index')
        ->middleware('permission:material_ledger.view');

    Route::get('/material-shortage-report', [MaterialShortageReportController::class, 'index'])
        ->name('material-shortage-report.index')
        ->middleware('permission:material_shortage_report.view');

        


    /*
    |--------------------------------------------------------------------------
    | Planning
    |--------------------------------------------------------------------------
    */

    Route::get('/weekly-plans/progress-dashboard', [WeeklyPlanController::class, 'progressDashboard'])
        ->name('weekly-plans.progress-dashboard')
        ->middleware('permission:weekly_plans.view');

    /* ROUTE SECTION: PLANNING — WEEKLY AND MONTHLY */
Route::resource('weekly-plans', WeeklyPlanController::class)
        ->middleware('permission:weekly_plans.view');

    Route::get('/monthly-plans/progress-dashboard', [MonthlyPlanController::class, 'progressDashboard'])
        ->name('monthly-plans.progress-dashboard')
        ->middleware('permission:monthly_plans.view');

    Route::resource('monthly-plans', MonthlyPlanController::class)
        ->middleware('permission:monthly_plans.view');

    Route::resource('tomorrow-plans', TomorrowPlanController::class)
        ->middleware('permission:tomorrow_plans.view');

    Route::patch('/tomorrow-plans/{tomorrowPlan}/submit', [TomorrowPlanController::class, 'submit'])
        ->name('tomorrow-plans.submit')
        ->middleware('permission:tomorrow_plans.create');

    Route::patch('/tomorrow-plans/{tomorrowPlan}/approve', [TomorrowPlanController::class, 'approve'])
        ->name('tomorrow-plans.approve')
        ->middleware('permission:tomorrow_plans.approve');

    Route::get('/plan-vs-actual', [PlanVsActualController::class, 'index'])
        ->name('plan-vs-actual.index')
        ->middleware('permission:plan_vs_actual.view');

    Route::get('/projects/{project}/activity-progress', [ActivityProgressController::class, 'index'])
        ->name('activity-progress.index')
        ->middleware('permission:activity_progress.view');


    /*
    |--------------------------------------------------------------------------
    | Site Issues
    |--------------------------------------------------------------------------
    */

    /* ROUTE SECTION: SITE — ISSUES AND PHOTOS */
Route::resource('site-issues', SiteIssueController::class)
        ->middleware('permission:site_issues.view');



        /*
|--------------------------------------------------------------------------
| Site Photos
|--------------------------------------------------------------------------
|
| Independent daily Site Photo reporting.
| Engineers record visual site evidence here instead of uploading
| general site photos directly into the DPR.
|
*/

Route::resource(
    'site-photos',
    SitePhotoController::class
)->parameters([
    'site-photos' => 'sitePhoto',
]);

Route::delete(
    '/site-photos/{sitePhoto}/photos/{photo}',
    [SitePhotoController::class, 'destroyPhoto']
)->name('site-photos.photos.destroy');
    /*
    |--------------------------------------------------------------------------
    | PMO & Verification
    |--------------------------------------------------------------------------
    */

    Route::get('/material-verifications', [MaterialVerificationController::class, 'index'])
        ->name('material-verifications.index')
        ->middleware('permission:material_verification.view');

    Route::get('/material-verifications/{materialReceived}', [MaterialVerificationController::class, 'show'])
        ->name('material-verifications.show')
        ->middleware('permission:material_verification.view');

    Route::post('/material-verifications/{materialReceived}/verify', [MaterialVerificationController::class, 'verify'])
        ->name('material-verifications.verify')
        ->middleware('permission:material_verification.verify');

    Route::get('/mapping-pending-queue', [MappingPendingQueueController::class, 'index'])
        ->name('mapping-pending-queue.index')
        ->middleware('permission:mapping_queue.view');

    Route::get('/mapping-pending-queue/{dprWorkItem}/edit', [MappingPendingQueueController::class, 'edit'])
        ->name('mapping-pending-queue.edit')
        ->middleware('permission:mapping_queue.manage');

    Route::put('/mapping-pending-queue/{dprWorkItem}', [MappingPendingQueueController::class, 'update'])
        ->name('mapping-pending-queue.update')
        ->middleware('permission:mapping_queue.manage');


   

    /*
|--------------------------------------------------------------------------
| Users
|--------------------------------------------------------------------------
*/

/* ROUTE SECTION: ADMINISTRATION — USERS */
Route::get('/users', [UserController::class, 'index'])
    ->name('users.index')
    ->middleware('permission:users.view');

Route::get('/users/create', [UserController::class, 'create'])
    ->name('users.create')
    ->middleware('permission:users.manage');

Route::post('/users/store', [UserController::class, 'store'])
    ->name('users.store')
    ->middleware('permission:users.manage');

Route::get('/users/{id}', [UserController::class, 'show'])
    ->whereNumber('id')
    ->name('users.show')
    ->middleware('permission:users.view');

Route::get('/users/{id}/edit', [UserController::class, 'edit'])
    ->whereNumber('id')
    ->name('users.edit')
    ->middleware('permission:users.manage');

Route::post('/users/{id}/update', [UserController::class, 'update'])
    ->whereNumber('id')
    ->name('users.update')
    ->middleware('permission:users.manage');

/*
|--------------------------------------------------------------------------
| User Password Management
|--------------------------------------------------------------------------
*/

Route::get('/users/{id}/password', [UserController::class, 'password'])
    ->whereNumber('id')
    ->name('users.password')
    ->middleware('permission:users.manage');

Route::post('/users/{id}/password', [UserController::class, 'updatePassword'])
    ->whereNumber('id')
    ->name('users.password.update')
    ->middleware('permission:users.manage');

/*
|--------------------------------------------------------------------------
| User Account Status Management
|--------------------------------------------------------------------------
*/

Route::post('/users/{id}/activate', [UserController::class, 'activate'])
    ->whereNumber('id')
    ->name('users.activate')
    ->middleware('permission:users.manage');

Route::post('/users/{id}/deactivate', [UserController::class, 'deactivate'])
    ->whereNumber('id')
    ->name('users.deactivate')
    ->middleware('permission:users.manage');

Route::post('/users/{id}/suspend', [UserController::class, 'suspend'])
    ->whereNumber('id')
    ->name('users.suspend')
    ->middleware('permission:users.manage');

Route::post('/users/{id}/exit', [UserController::class, 'exitUser'])
    ->whereNumber('id')
    ->name('users.exit')
    ->middleware('permission:users.manage');

    /*
|--------------------------------------------------------------------------
| Department Master
|--------------------------------------------------------------------------
*/

Route::get('/departments', [DepartmentController::class, 'index'])
    ->name('departments.index')
    ->middleware('permission:departments.view');

Route::get('/departments/create', [DepartmentController::class, 'create'])
    ->name('departments.create')
    ->middleware('permission:departments.manage');

Route::post('/departments/store', [DepartmentController::class, 'store'])
    ->name('departments.store')
    ->middleware('permission:departments.manage');

Route::get('/departments/{id}', [DepartmentController::class, 'show'])
    ->whereNumber('id')
    ->name('departments.show')
    ->middleware('permission:departments.view');

Route::get('/departments/{id}/edit', [DepartmentController::class, 'edit'])
    ->whereNumber('id')
    ->name('departments.edit')
    ->middleware('permission:departments.manage');

Route::post('/departments/{id}/update', [DepartmentController::class, 'update'])
    ->whereNumber('id')
    ->name('departments.update')
    ->middleware('permission:departments.manage');

Route::post('/departments/{id}/activate', [DepartmentController::class, 'activate'])
    ->whereNumber('id')
    ->name('departments.activate')
    ->middleware('permission:departments.manage');

Route::post('/departments/{id}/deactivate', [DepartmentController::class, 'deactivate'])
    ->whereNumber('id')
    ->name('departments.deactivate')
    ->middleware('permission:departments.manage');


/*
|--------------------------------------------------------------------------
| Employee Designation Master
|--------------------------------------------------------------------------
*/

Route::get('/employee-designations', [EmployeeDesignationController::class, 'index'])
    ->name('employee-designations.index')
    ->middleware('permission:employee_designations.view');

Route::get('/employee-designations/create', [EmployeeDesignationController::class, 'create'])
    ->name('employee-designations.create')
    ->middleware('permission:employee_designations.manage');

Route::post('/employee-designations/store', [EmployeeDesignationController::class, 'store'])
    ->name('employee-designations.store')
    ->middleware('permission:employee_designations.manage');

Route::get('/employee-designations/{id}', [EmployeeDesignationController::class, 'show'])
    ->whereNumber('id')
    ->name('employee-designations.show')
    ->middleware('permission:employee_designations.view');

Route::get('/employee-designations/{id}/edit', [EmployeeDesignationController::class, 'edit'])
    ->whereNumber('id')
    ->name('employee-designations.edit')
    ->middleware('permission:employee_designations.manage');

Route::post('/employee-designations/{id}/update', [EmployeeDesignationController::class, 'update'])
    ->whereNumber('id')
    ->name('employee-designations.update')
    ->middleware('permission:employee_designations.manage');

Route::post('/employee-designations/{id}/activate', [EmployeeDesignationController::class, 'activate'])
    ->whereNumber('id')
    ->name('employee-designations.activate')
    ->middleware('permission:employee_designations.manage');

Route::post('/employee-designations/{id}/deactivate', [EmployeeDesignationController::class, 'deactivate'])
    ->whereNumber('id')
    ->name('employee-designations.deactivate')
    ->middleware('permission:employee_designations.manage');

     /*
    |--------------------------------------------------------------------------
    | Administration
    |--------------------------------------------------------------------------
    */
    /* ROUTE SECTION: ADMINISTRATION — ROLES AND PERMISSIONS */
Route::resource('roles', RoleController::class)
        ->middleware('permission:roles.view');

    Route::resource('permissions', PermissionController::class)
        ->middleware('permission:permissions.view');

    Route::get('/role-permissions', [RolePermissionController::class, 'index'])
        ->name('role-permissions.index')
        ->middleware('permission:role_permissions.view');

    Route::get('/role-permissions/{role}/edit', [RolePermissionController::class, 'edit'])
        ->name('role-permissions.edit')
        ->middleware('permission:role_permissions.manage');

    Route::put('/role-permissions/{role}', [RolePermissionController::class, 'update'])
        ->name('role-permissions.update')
        ->middleware('permission:role_permissions.manage');

    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->name('audit-logs.index')
        ->middleware('permission:audit_trail.view');

    Route::get('/audit-logs/{auditLog}', [AuditLogController::class, 'show'])
        ->name('audit-logs.show')
        ->middleware('permission:audit_trail.view');
});

/*
|==========================================================================
| CLIENT PORTAL — LOGIN, PROJECTS, DOCUMENTS AND LOGOUT
|==========================================================================
*/
Route::prefix('client')->name('client.')->group(function () {
    Route::middleware('guest:client')->group(function () {
        Route::get('/login', [\App\Http\Controllers\ClientControl\ClientSessionController::class, 'loginForm'])->name('login');
        Route::post('/login', [\App\Http\Controllers\ClientControl\ClientSessionController::class, 'login'])->middleware('throttle:5,1')->name('login.submit');
    });
    Route::middleware(['auth:client', \App\Http\Middleware\EnsureClientAccess::class])->group(function () {
        Route::get('/projects', [\App\Http\Controllers\ClientControl\ClientProjectController::class, 'index'])->name('projects.index');
        Route::get('/projects/{project}', [\App\Http\Controllers\ClientControl\ClientProjectController::class, 'show'])->whereNumber('project')->name('projects.show');
        Route::get('/projects/{project}/support', [\App\Http\Controllers\ClientControl\ClientSupportPortalController::class, 'index'])->whereNumber('project')->name('support.index');
        Route::post('/projects/{project}/support', [\App\Http\Controllers\ClientControl\ClientSupportPortalController::class, 'store'])->whereNumber('project')->middleware('throttle:10,1')->name('support.store');
        Route::get('/projects/{project}/support/{ticket}', [\App\Http\Controllers\ClientControl\ClientSupportPortalController::class, 'show'])->whereNumber('project')->whereNumber('ticket')->name('support.show');
        Route::post('/projects/{project}/support/{ticket}/reply', [\App\Http\Controllers\ClientControl\ClientSupportPortalController::class, 'reply'])->whereNumber('project')->whereNumber('ticket')->middleware('throttle:20,1')->name('support.reply');
        Route::get('/projects/{project}/support/{ticket}/attachments/{attachment}', [\App\Http\Controllers\ClientControl\ClientSupportPortalController::class, 'attachment'])->whereNumber('project')->whereNumber('ticket')->whereNumber('attachment')->name('support.attachment');
        // Client payment statement: published snapshot only, client guard and project grant enforced.
        Route::get('/projects/{project}/payments', [\App\Http\Controllers\ClientControl\ClientPaymentPublicationController::class, 'clientStatement'])
            ->whereNumber('project')->name('payments.show');
// Client Control — My Decisions
Route::get(
    '/projects/{project}/decisions',
    [\App\Http\Controllers\ClientControl\ClientDecisionPortalController::class, 'index']
)->whereNumber('project')->name('decisions.index');

Route::get(
    '/projects/{project}/decisions/{decision}',
    [\App\Http\Controllers\ClientControl\ClientDecisionPortalController::class, 'show']
)->whereNumber('project')->whereNumber('decision')->name('decisions.show');

Route::post(
    '/projects/{project}/decisions/{decision}/respond',
    [\App\Http\Controllers\ClientControl\ClientDecisionPortalController::class, 'respond']
)->whereNumber('project')->whereNumber('decision')->name('decisions.respond');

Route::get(
    '/projects/{project}/decisions/{decision}/files/{file}/download',
    [\App\Http\Controllers\ClientControl\ClientDecisionPortalController::class, 'download']
)->whereNumber('project')->whereNumber('decision')->whereNumber('file')->name('decisions.files.download');
        /*
        |--------------------------------------------------------------------------
        | CLIENT PORTAL — DOCUMENT VAULT (CLIENT AUTHENTICATION)
        |--------------------------------------------------------------------------
        | These routes must remain inside auth:client + EnsureClientAccess.
        | ClientVaultPortalController must enforce project grants, visibility,
        | published-version checks, and private-file download authorization.
        */
        Route::get('/projects/{project}/drawings', [\App\Http\Controllers\ClientControl\ClientDrawingPortalController::class, 'index'])->whereNumber('project')->name('drawings.index');
        Route::post('/projects/{project}/drawings/{publication}/respond', [\App\Http\Controllers\ClientControl\ClientDrawingPortalController::class, 'respond'])->whereNumber('project')->whereNumber('publication')->name('drawings.respond');
        Route::get('/projects/{project}/drawings/{publication}/{mode}', [\App\Http\Controllers\ClientControl\ClientDrawingPortalController::class, 'file'])->whereNumber('project')->whereNumber('publication')->whereIn('mode',['preview','download'])->name('drawings.file');
        Route::get('/projects/{project}/documents', [\App\Http\Controllers\ClientControl\ClientVaultPortalController::class, 'index'])
            ->whereNumber('project')->name('vault.index');
        Route::get('/projects/{project}/documents/{document}/preview', [\App\Http\Controllers\ClientControl\ClientVaultPortalController::class, 'preview'])
            ->whereNumber('project')->whereNumber('document')->name('vault.preview');
        Route::get('/projects/{project}/documents/{document}/download', [\App\Http\Controllers\ClientControl\ClientVaultPortalController::class, 'download'])
            ->whereNumber('project')->whereNumber('document')->name('vault.download');
        /*
         | CLIENT PORTAL — PUBLISHED QUALITY TEST RESULTS (VIEW ONLY)
         | ClientQualityPortalController must independently check the client's
         | project grant, published result status and evidence ownership.
         | Evidence must be streamed inline from private storage, not exposed
         | via a public file URL or attachment/download response.
         */
        Route::get('/projects/{project}/quality', [\App\Http\Controllers\ClientControl\ClientQualityPortalController::class, 'index'])
            ->whereNumber('project')->name('quality.index');
        Route::get('/projects/{project}/quality/{result}', [\App\Http\Controllers\ClientControl\ClientQualityPortalController::class, 'show'])
            ->whereNumber('project')->whereNumber('result')->name('quality.show');
        Route::get('/projects/{project}/quality/{result}/evidence/{evidence}', [\App\Http\Controllers\ClientControl\ClientQualityPortalController::class, 'evidence'])
            ->whereNumber('project')->whereNumber('result')->whereNumber('evidence')->name('quality.evidence');

        Route::get('/change-password', [\App\Http\Controllers\ClientControl\ClientSessionController::class, 'changePasswordForm'])->name('password.edit');
        Route::put('/change-password', [\App\Http\Controllers\ClientControl\ClientSessionController::class, 'changePassword'])->middleware('throttle:5,1')->name('password.update');
        Route::post('/logout', [\App\Http\Controllers\ClientControl\ClientSessionController::class, 'logout'])->name('logout');
    });
});


/*
|==========================================================================
| AUTH — FRAMEWORK AUTHENTICATION ROUTES
|==========================================================================
*/
require __DIR__.'/auth.php';

// Client Control — Construction Drawings (internal only)
Route::middleware('auth:web')->prefix('client-control/drawings')->name('client-control.admin.drawings.')->group(function () {
    Route::controller(\App\Http\Controllers\ClientControl\ClientDrawingMasterController::class)->group(function () {
        Route::get('/masters','index')->name('masters.index');
        Route::post('/masters/{kind}','store')->name('masters.store');
        Route::put('/masters/{kind}/{id}','update')->whereNumber('id')->name('masters.update');
        Route::patch('/masters/{kind}/{id}/status','status')->whereNumber('id')->name('masters.status');
    });
    Route::controller(\App\Http\Controllers\ClientControl\ClientDrawingAdminController::class)->group(function () {
        Route::get('/','index')->name('index');
        Route::get('/create','create')->name('create');
        Route::get('/locations/{project}','locations')->whereNumber('project')->name('locations');
        Route::post('/{drawing}/files','upload')->whereNumber('drawing')->name('upload');
        Route::get('/{drawing}/revise','revise')->whereNumber('drawing')->name('revise');
        Route::post('/{drawing}/revisions','storeRevision')->whereNumber('drawing')->name('revisions.store');
        Route::post('/{drawing}/revisions/{revision}/workflow/{action}','workflow')->whereNumber('drawing')->whereNumber('revision')->name('workflow');
        Route::get('/{drawing}/files/{file}/preview','preview')->whereNumber('drawing')->whereNumber('file')->name('preview');
        Route::get('/{drawing}/files/{file}','download')->whereNumber('drawing')->whereNumber('file')->name('download');

        Route::post('/','store')->name('store');
        Route::get('/{drawing}','show')->whereNumber('drawing')->name('show');
        Route::get('/{drawing}/edit','edit')->whereNumber('drawing')->name('edit');
        Route::put('/{drawing}','update')->whereNumber('drawing')->name('update');
    });
});

// Client Control — Project Contact Directory
Route::middleware('auth:web')->prefix('client-control/support/contacts')->name('client-control.admin.support.contacts.')->controller(\App\Http\Controllers\ClientControl\ClientSupportContactController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/{project}', 'store')->whereNumber('project')->name('store');
    Route::put('/{project}/{contact}', 'update')->whereNumber('project')->whereNumber('contact')->name('update');
});

Route::middleware('auth:web')->prefix('client-control/support/tickets')->name('client-control.admin.support.tickets.')->controller(\App\Http\Controllers\ClientControl\ClientSupportDeskController::class)->group(function () {
 Route::get('/', 'index')->name('index');
 Route::get('/create', 'create')->name('create');
 Route::post('/', 'store')->name('store');
 Route::get('/export/{format}', 'exportRegister')->whereIn('format',['pdf','xlsx'])->name('export');
 Route::get('/{ticket}/export/{format}', 'exportTicket')->whereNumber('ticket')->whereIn('format',['pdf','xlsx'])->name('export-ticket');
 Route::get('/{ticket}', 'show')->whereNumber('ticket')->name('show');
 Route::post('/{ticket}/manage','manage')->whereNumber('ticket')->name('manage');
 Route::post('/{ticket}/reply','reply')->whereNumber('ticket')->middleware('throttle:20,1')->name('reply');
 Route::get('/{ticket}/attachments/{attachment}','attachment')->whereNumber('ticket')->whereNumber('attachment')->name('attachment');
});


Route::middleware('auth:web')->prefix('notifications')->name('erp.notifications.')->controller(\App\Http\Controllers\ErpNotificationController::class)->group(function(){
 Route::get('/', 'index')->name('index');
 Route::post('/read-all', 'readAll')->name('read-all');
 Route::post('/{id}/open', 'open')->whereUuid('id')->name('open');
 Route::post('/{id}/read', 'read')->whereUuid('id')->name('read');
});
