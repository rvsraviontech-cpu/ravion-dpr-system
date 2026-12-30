<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\Activity;
use App\Models\ActivityDivision;
use App\Models\ActivityMapping;
use App\Models\Contractor;
use App\Models\DprWorkPhoto;
use App\Models\MaterialConsumed;
use App\Services\MaterialInventoryService;
use App\Models\Labour;
use App\Services\PresentLabourService;
use App\Models\Project;
use App\Models\ProjectBlock;
use App\Models\ProjectFloor;
use App\Models\ProjectRoom;
use App\Models\ProjectSubspace;
use App\Models\ProjectUnit;
use App\Models\WorkDoneHeader;
use App\Models\WorkDoneItem;
use App\Models\WorkActivity;
use App\Models\WorkStage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class WorkDoneController extends Controller
{
    private const PHOTO_TYPES = [
        'Before Work',
        'During Work',
        'Completed Work',
        'Quality Inspection',
        'Measurement',
        'Hidden Work',
        'Other',
    ];

    private const EXECUTION_STATUSES = [
        'Not Started',
        'In Progress',
        'Completed',
        'On Hold',
        'Rework',
        'Inspection Pending',
    ];

    /**
     * Display Daily Work Execution headers.
     */
    public function index(Request $request): View
    {
        $query = WorkDoneHeader::query()
            ->with([
                'project',
                'engineer',
                'items' => fn ($itemQuery) => $itemQuery
                    ->with([
                        'workStage',
                        'activityDivision',
                        'activity',
                        'activityMapping',
                        'workActivity',
                        'bibleOperation',
                        'contractor',
                        'block',
                        'floor',
                        'unitLocation',
                        'room',
                        'subspace',
                        'materialConsumptions.items.materialType',
                        'materialConsumptions.items.brand',
                        'materialConsumptions.items.specification',
                        'materialConsumptions.items.grade',
                        'materialConsumptions.items.unit',
                        'photos.uploader',
                        'dpr',
                    ]),
            ]);

        if ($this->isEngineer()) {
            $query->where('user_id', auth()->id());
        }

        if ($request->filled('project_id')) {
            $query->where(
                'project_id',
                $request->integer('project_id')
            );
        }

        if ($request->filled('work_date')) {
            $query->whereDate(
                'work_date',
                $request->input('work_date')
            );
        }

        if (
            $request->filled('user_id')
            && ! $this->isEngineer()
        ) {
            $query->where(
                'user_id',
                $request->integer('user_id')
            );
        }

        if ($request->filled('dpr_link')) {
            if ($request->input('dpr_link') === 'linked') {
                $query->whereHas(
                    'items',
                    fn (Builder $itemQuery) =>
                        $itemQuery->whereNotNull('dpr_id')
                );
            }

            if ($request->input('dpr_link') === 'unlinked') {
                $query->whereHas(
                    'items',
                    fn (Builder $itemQuery) =>
                        $itemQuery->whereNull('dpr_id')
                );
            }
        }

        if ($request->filled('search')) {
            $search = trim(
                $request->string('search')->toString()
            );

            $query->where(function (Builder $builder) use ($search) {
                $builder
                    ->where('remarks', 'like', "%{$search}%")
                    ->orWhereHas(
                        'project',
                        fn (Builder $projectQuery) =>
                            $projectQuery->where(
                                'project_name',
                                'like',
                                "%{$search}%"
                            )
                    )
                    ->orWhereHas(
                        'items.activity',
                        fn (Builder $activityQuery) =>
                            $activityQuery->where(
                                'activity_name',
                                'like',
                                "%{$search}%"
                            )
                    )
                    ->orWhereHas(
                        'items.activityMapping',
                        fn (Builder $mappingQuery) =>
                            $mappingQuery->where(
                                'activity_name',
                                'like',
                                "%{$search}%"
                            )
                    )
                    ->orWhereHas(
                        'items.workActivity',
                        fn (Builder $activityQuery) =>
                            $activityQuery->where(
                                'name',
                                'like',
                                "%{$search}%"
                            )
                    )
                    ->orWhereHas(
                        'items.contractor',
                        fn (Builder $contractorQuery) =>
                            $contractorQuery->where(
                                'contractor_name',
                                'like',
                                "%{$search}%"
                            )
                    );
            });
        }

        $workDoneHeaders = $query
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $projects = $this->availableProjects();

        $engineers = $this->isEngineer()
            ? collect([auth()->user()])
            : \App\Models\User::query()
                ->whereHas(
                    'role',
                    fn (Builder $roleQuery) =>
                        $roleQuery->where('name', 'Engineer')
                )
                ->orderBy('name')
                ->get();

        return view(
            'work-done.index',
            compact(
                'workDoneHeaders',
                'projects',
                'engineers'
            )
        );
    }

    /**
     * Show create form.
     */
    public function create(): View
    {
        return view(
            'work-done.form',
            ['workDone' => null] + $this->formWorks() + $this->formData()
        );
    }

    /**
     * Store one header with multiple Work Activity cards.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $this->validatePayload($request);

        $projectId = (int) $validated['project_id'];
        $workDate = $validated['work_date'];

        $this->ensureProjectAccess($projectId);

        $this->validateWorks(
            works: $validated['works'],
            projectId: $projectId,
            workDate: $workDate,
            engineerId: auth()->id()
        );

        $storedPaths = [];

        try {
            $header = DB::transaction(
                function () use (
                    $request,
                    $validated,
                    $projectId,
                    $workDate,
                    &$storedPaths
                ): WorkDoneHeader {
                    /*
                     * One header per Project + Engineer + Date.
                     * If an engineer returns later and adds more activities,
                     * we append to the same daily header.
                     */
                    $header = WorkDoneHeader::query()
                        ->firstOrCreate(
                            [
                                'project_id' => $projectId,
                                'user_id' => auth()->id(),
                                'work_date' => $workDate,
                            ],
                            [
                                'status' => 'Draft',
                                'remarks' => $this->nullableTrim(
                                    $validated['remarks'] ?? null
                                ),
                            ]
                        );

                    $header = WorkDoneHeader::whereKey($header->id)->lockForUpdate()->firstOrFail();
                    abort_unless($header->status === 'Draft', 409, 'Work Done for this project and date is already sent for PMO review, so more activities cannot be added.');

                    if (
                        array_key_exists('remarks', $validated)
                        && $header->remarks !== $this->nullableTrim(
                            $validated['remarks']
                        )
                    ) {
                        $header->update([
                            'remarks' => $this->nullableTrim(
                                $validated['remarks']
                            ),
                        ]);
                    }

                    $startingSortOrder = (int) $header->items()
                        ->max('sort_order');

                    foreach (
                        $validated['works']
                        as $workIndex => $workData
                    ) {
                        $workItem = $header->items()->create(
                            $this->workItemAttributes(
                                workData: $workData,
                                sortOrder: $startingSortOrder
                                    + $workIndex
                                    + 1
                            )
                        );
                        $this->saveReportedResources($workItem, $workData, $workIndex, $projectId, $workDate);

                        $this->storeWorkPhotos(
                            request: $request,
                            workItem: $workItem,
                            workIndex: $workIndex,
                            storedPaths: $storedPaths
                        );
                    }

                    $header->load($this->headerRelationships());

                    AuditHelper::log(
                        'Daily Work Execution',
                        'Created',
                        'WorkDoneHeader',
                        $header->id,
                        'Daily Work Execution activities saved.',
                        null,
                        $this->auditHeaderValues($header)
                    );

                    return $header;
                }
            );

            return $this->saved(
                $request,
                route('work-done.create'),
                'Work Done saved successfully. You can add more activities for the same Project and Date if required.'
            );
        } catch (ValidationException $exception) {
            $this->deleteStoredPaths($storedPaths);
            throw $exception;
        } catch (Throwable $exception) {
            $this->deleteStoredPaths($storedPaths);
            report($exception);

            return $this->notSaved($request, $exception, 'Unable to save Work Done. Nothing was saved. Please try again.');
        }
    }

    /**
     * Display one Daily Work Execution header.
     */
    public function show(
        WorkDoneHeader $workDone
    ): View {
        $workDone->load(
            $this->headerRelationships()
        );

        $this->ensureHeaderAccess($workDone);

        $itemIds = $workDone->items->pluck('id')->all();

        $reportedMaterials = DB::table('work_done_reported_materials as r')
            ->leftJoin('material_types as mt', 'mt.id', '=', 'r.material_type_id')
            ->leftJoin('brand_masters as bm', 'bm.id', '=', 'r.brand_master_id')
            ->leftJoin('material_specifications as ms', 'ms.id', '=', 'r.material_specification_id')
            ->leftJoin('material_grades as mg', 'mg.id', '=', 'r.material_grade_id')
            ->leftJoin('unit_masters as um', 'um.id', '=', 'r.unit_master_id')
            ->whereIn('r.work_done_item_id', $itemIds)
            ->orderBy('r.sort_order')
            ->select('r.*', 'mt.material_type_name as material_name', 'bm.brand_name as brand_name',
                'ms.specification_name as specification_name', 'mg.grade_name as grade_name', 'um.unit_name as unit_name')
            ->get()->groupBy('work_done_item_id');

        // Null while the site has no attendance for the day.
        $presentLabour = app(PresentLabourService::class);
        $presentIds = $presentLabour->attendanceState($workDone->project_id, $workDone->work_date->format('Y-m-d')) === 'none'
            ? null
            : $presentLabour->on($workDone->project_id, $workDone->work_date->format('Y-m-d'))->keys()->all();

        $reportedMachinery = DB::table('work_done_item_machinery')
            ->whereIn('work_done_item_id', $itemIds)
            ->orderBy('sort_order')
            ->get()->groupBy('work_done_item_id');

        return view('work-done.show', compact(
            'workDone', 'reportedMaterials', 'presentIds', 'reportedMachinery'
        ));
    }

    /**
     * Show edit form.
     */
    public function edit(
        WorkDoneHeader $workDone
    ): View {
        $workDone->load(
            $this->headerRelationships()
        );

        $this->ensureHeaderAccess($workDone);

        abort_unless(in_array($workDone->status, ['Draft','Returned'], true), 409, 'This Work Done entry is locked.');

        return view(
            'work-done.form',
            array_merge(
                compact('workDone'),
                $this->formWorks($workDone),
                $this->formData(
                    projectId: $workDone->project_id,
                    workDate: $workDone->work_date?->format('Y-m-d'),
                    engineerId: $workDone->user_id,
                    headerId: $workDone->id
                )
            )
        );
    }

    /**
     * Update header and its Work Activities.
     *
     * Existing DPR-linked Work Activities are protected and are not deleted
     * or edited by this standalone screen.
     */
    public function update(
        Request $request,
        WorkDoneHeader $workDone
    ): RedirectResponse|JsonResponse {
        $workDone->load(
            $this->headerRelationships()
        );

        $this->ensureHeaderAccess($workDone);

        abort_unless(in_array($workDone->status, ['Draft','Returned'], true), 409, 'This Work Done entry is locked.');

        $validated = $this->validatePayload(
            $request,
            updating: true
        );

        $projectId = (int) $validated['project_id'];
        $workDate = $validated['work_date'];

        $this->ensureProjectAccess($projectId);

        if ($projectId !== (int) $workDone->project_id || $workDate !== $workDone->work_date?->format('Y-m-d')) {
            throw ValidationException::withMessages([
                'project_id' => 'Project and Work Date cannot be changed while editing a saved daily execution record.',
            ]);
        }

        $this->validateWorks(
            works: $validated['works'],
            projectId: $projectId,
            workDate: $workDate,
            engineerId: $workDone->user_id,
            headerId: $workDone->id
        );

        $storedPaths = [];
        $pathsToDeleteAfterCommit = [];

        try {
            DB::transaction(
                function () use (
                    $request,
                    $validated,
                    $projectId,
                    $workDate,
                    $workDone,
                    &$storedPaths,
                    &$pathsToDeleteAfterCommit
                ): void {
                    $lockedHeader = WorkDoneHeader::whereKey($workDone->id)->lockForUpdate()->firstOrFail();
                    abort_unless(in_array($lockedHeader->status,['Draft','Returned'],true),409,'Entry is locked.');
                    if ($lockedHeader->status === 'Returned') {
                        $existing = $lockedHeader->items()->lockForUpdate()->get();
                        $provided = collect($validated['works'])->pluck('id')->filter()->map(fn($id)=>(int)$id)->sort()->values()->all();
                        $expected = $existing->pluck('id')->map(fn($id)=>(int)$id)->sort()->values()->all();
                        abort_unless($provided === $expected && count($validated['works']) === count($expected),409,'Corrections must preserve all existing activities.');
                        foreach($validated['works'] as $workData) {
                            $saved = $existing->firstWhere('id',(int)$workData['id']);
                            abort_unless($saved,409);
                            if ($saved->review_status !== 'Returned') {
                                // Non-returned records cannot be modified by the edit form.
                                // Prevent edits to approved and awaiting-review activities.
                                $incoming = $this->workItemAttributes(workData:$workData,sortOrder:$saved->sort_order);
                                foreach($incoming as $key=>$value) {
                                    abort_unless((string)($saved->{$key} ?? '') === (string)($value ?? ''),409,'Only returned activities can be corrected.');
                                }
                                abort_if(!empty($workData['remove_photo_ids']),409);
                            }
                        }
                    }
                    $oldValues =
                        $this->auditHeaderValues($workDone);

                    $workDone->update([
                        'project_id' => $projectId,
                        'work_date' => $workDate,
                        'remarks' => $this->nullableTrim(
                            $validated['remarks'] ?? null
                        ),
                    ]);

                    $submittedExistingIds = collect(
                        $validated['works']
                    )
                        ->pluck('id')
                        ->filter()
                        ->map(fn ($id) => (int) $id)
                        ->values();

                    /*
                     * Delete only unlinked activities omitted from the form.
                     * DPR-linked activities are protected.
                     */
                    $deletableItems = $workDone->items()
                        ->whereNull('dpr_id');

                    if ($submittedExistingIds->isNotEmpty()) {
                        $deletableItems->whereNotIn(
                            'id',
                            $submittedExistingIds
                        );
                    }

                    $itemsToDelete = $deletableItems
                        ->with('photos')
                        ->get();

                    foreach ($itemsToDelete as $itemToDelete) {
                        foreach ($itemToDelete->photos as $photo) {
                            $pathsToDeleteAfterCommit[] =
                                $photo->file_path;
                        }

                        MaterialConsumed::query()
                            ->where(
                                'work_done_item_id',
                                $itemToDelete->id
                            )
                            ->update([
                                'work_done_item_id' => null,
                            ]);

                        $itemToDelete->delete();
                    }

                    foreach (
                        $validated['works']
                        as $workIndex => $workData
                    ) {
                        $existingId = isset($workData['id'])
                            ? (int) $workData['id']
                            : null;

                        if ($existingId) {
                            $workItem = $workDone->items()
                                ->whereKey($existingId)
                                ->firstOrFail();

                            if ($workItem->dpr_id !== null) {
                                /*
                                 * Linked activity is immutable here.
                                 * Keep it exactly as approved/linked.
                                 */
                                continue;
                            }

                            if ($lockedHeader->status === 'Returned' && $workItem->review_status !== 'Returned') { continue; }

                            $workItem->update(
                                $this->workItemAttributes(
                                    workData: $workData,
                                    sortOrder: $workIndex + 1
                                )
                            );
                        } else {
                            $workItem = $workDone->items()->create(
                                $this->workItemAttributes(
                                    workData: $workData,
                                    sortOrder: $workIndex + 1
                                )
                            );
                        }
                        $this->saveReportedResources($workItem, $workData, $workIndex, $projectId, $workDate);

                        $removePhotoIds = collect(
                            $workData['remove_photo_ids'] ?? []
                        )
                            ->map(fn ($id) => (int) $id)
                            ->unique()
                            ->values();

                        if ($removePhotoIds->isNotEmpty()) {
                            $photosToRemove = $workItem->photos()
                                ->whereIn('id', $removePhotoIds)
                                ->get();

                            foreach ($photosToRemove as $photo) {
                                $pathsToDeleteAfterCommit[] =
                                    $photo->file_path;

                                $photo->delete();
                            }
                        }

                        $this->storeWorkPhotos(
                            request: $request,
                            workItem: $workItem,
                            workIndex: $workIndex,
                            storedPaths: $storedPaths
                        );
                    }

                    $workDone->load(
                        $this->headerRelationships()
                    );

                    AuditHelper::log(
                        'Daily Work Execution',
                        'Updated',
                        'WorkDoneHeader',
                        $workDone->id,
                        'Daily Work Execution updated.',
                        $oldValues,
                        $this->auditHeaderValues($workDone)
                    );
                }
            );

            $this->deleteStoredPaths(
                $pathsToDeleteAfterCommit
            );

            return $this->saved(
                $request,
                route('work-done.show', $workDone),
                'Work Done updated successfully.'
            );
        } catch (ValidationException $exception) {
            $this->deleteStoredPaths($storedPaths);
            throw $exception;
        } catch (Throwable $exception) {
            $this->deleteStoredPaths($storedPaths);
            report($exception);

            return $this->notSaved($request, $exception, 'Unable to update Work Done. Nothing was saved. Please try again.');
        }
    }

    /**
     * Delete header only when none of its Work Activities are DPR-linked.
     */
    public function destroy(
        WorkDoneHeader $workDone
    ): RedirectResponse {
        $workDone->load(
            $this->headerRelationships()
        );

        $this->ensureHeaderAccess($workDone);

        abort_unless($workDone->status === 'Draft',409,'Submitted and reviewed Work Done entries cannot be deleted.');

        abort_if(
            $workDone->items->contains(
                fn (WorkDoneItem $item) =>
                    $item->dpr_id !== null
            ),
            403,
            'This Work Done record contains activities already linked to a DPR.'
        );

        $oldValues =
            $this->auditHeaderValues($workDone);

        $photoPaths = $workDone->items
            ->flatMap(fn (WorkDoneItem $item) =>
                $item->photos->pluck('file_path')
            )
            ->filter()
            ->values()
            ->all();

        DB::transaction(
            function () use (
                $workDone,
                $oldValues
            ): void {
                MaterialConsumed::query()
                    ->whereIn(
                        'work_done_item_id',
                        $workDone->items->pluck('id')
                    )
                    ->update([
                        'work_done_item_id' => null,
                    ]);

                $headerId = $workDone->id;

                $workDone->delete();

                AuditHelper::log(
                    'Daily Work Execution',
                    'Deleted',
                    'WorkDoneHeader',
                    $headerId,
                    'Daily Work Execution deleted.',
                    $oldValues,
                    null
                );
            }
        );

        $this->deleteStoredPaths($photoPaths);

        return redirect()
            ->route('work-done.index')
            ->with(
                'success',
                'Work Done deleted successfully.'
            );
    }

    /**
     * AJAX endpoint used by Create/Edit Material Used section.
     *
     * Returns standalone Material Consumed headers for the same project/date/
     * engineer which are not assigned to another Work Activity.
     */
    public function availableMaterials(Request $request, MaterialInventoryService $inventory): JsonResponse
    {
        $input = $request->validate([
            'project_id' => ['required','integer','exists:projects,id'],
            'work_date' => ['nullable','date'],
        ]);
        $projectId = (int) $input['project_id'];
        $this->ensureProjectAccess($projectId);
        return response()->json(['data' => $inventory->reportableOn($projectId, $input['work_date'] ?? now()->toDateString())]);
    }

    /** Who is marked present at the site that day, for choosing the labour of each activity. */
    public function availableLabour(Request $request, PresentLabourService $labour): JsonResponse
    {
        $input = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'work_date' => ['required', 'date'],
            'header_id' => ['nullable', 'integer'],
        ]);
        $projectId = (int) $input['project_id'];
        $this->ensureProjectAccess($projectId);

        $savedWork = $labour->savedWork($projectId, $input['work_date'], isset($input['header_id']) ? (int) $input['header_id'] : null);

        return response()->json([
            'attendance' => $labour->attendanceState($projectId, $input['work_date']),
            'data' => $labour->on($projectId, $input['work_date'])
                ->map(fn (array $row): array => Arr::except($row, ['contractor_id', 'labour_group_id'])
                    + ['saved_work' => $savedWork->get($row['id'], [])])
                ->values(),
        ]);
    }

    /** Reported usage only. No MaterialConsumed writes, reservations or inventory changes. */
    private function saveReportedResources(WorkDoneItem $item, array $work, int $workIndex, int $projectId, string $workDate): void
    {
        // The form sends nothing for a list that was emptied.
        $work += ['materials_used' => [], 'machinery_used' => []];

        $inventory = app(MaterialInventoryService::class)->reportableOn($projectId, $workDate)->keyBy('stock_key');
        $totals = [];
        foreach ($work['materials_used'] as $i => $row) {
            $key = $row['stock_key'];
            $stock = $inventory->get($key);
            if (!$stock) {
                throw ValidationException::withMessages(["works.{$workIndex}.materials_used.{$i}.stock_key" => 'This material is not in the site stock for this date. Enter it in Material Received first.']);
            }
            $totals[$key] = ($totals[$key] ?? 0) + (float)$row['quantity'];
            if ($totals[$key] > (float)$stock['available_qty'] + 0.000001) {
                throw ValidationException::withMessages(["works.{$workIndex}.materials_used.{$i}.quantity" => 'Only ' . $stock['available_qty'] . ' ' . $stock['unit_name'] . ' of ' . $stock['material_type_name'] . ' was at site for this date.']);
            }
        }
        DB::table('work_done_reported_materials')->where('work_done_item_id', $item->id)->delete();
        foreach (array_values($work['materials_used']) as $i => $row) {
            $stock = $inventory->get($row['stock_key']);
            DB::table('work_done_reported_materials')->insert([
                'work_done_item_id'=>$item->id, 'stock_key'=>$stock['stock_key'],
                'material_type_id'=>$stock['material_type_id'], 'brand_master_id'=>$stock['brand_master_id'],
                'material_specification_id'=>$stock['material_specification_id'], 'material_grade_id'=>$stock['material_grade_id'],
                'unit_master_id'=>$stock['unit_master_id'], 'quantity_reported'=>$row['quantity'],
                'sort_order'=>$i+1, 'created_at'=>now(), 'updated_at'=>now(),
            ]);
        }

        DB::table('work_done_item_machinery')->where('work_done_item_id', $item->id)->delete();
        foreach (array_values($work['machinery_used']) as $i => $machine) {
            DB::table('work_done_item_machinery')->insert([
                'work_done_item_id' => $item->id,
                'equipment_name' => trim($machine['equipment_name']),
                'quantity' => (int) $machine['quantity'],
                'operating_hours' => $machine['operating_hours'] ?? null,
                'sort_order' => $i + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->saveLabour($item, $work['labour_ids'] ?? [], $workIndex, $projectId, $workDate);
    }

    /** The labourers who did this activity. Each must be marked present at the site that day. */
    private function saveLabour(WorkDoneItem $item, array $labourIds, int $workIndex, int $projectId, string $workDate): void
    {
        $labourIds = collect($labourIds)->map(fn ($id): int => (int) $id)->filter()->unique()->values();

        // Entries made before labour was chosen by name keep their counts until names replace them.
        $item->labours()->when($labourIds->isEmpty(), fn ($rows) => $rows->whereNotNull('labour_id'))->delete();

        if ($labourIds->isEmpty()) {
            return;
        }

        $present = app(PresentLabourService::class)->on($projectId, $workDate);
        $missing = $labourIds->diff($present->keys());

        if ($missing->isNotEmpty()) {
            $names = Labour::withTrashed()->whereKey($missing)->orderBy('full_name')->pluck('full_name')->implode(', ');
            throw ValidationException::withMessages([
                "works.{$workIndex}.labour_ids" => 'Not marked present at this site on '
                    .Carbon::parse($workDate)->format('d M Y').': '.($names ?: 'the chosen labour')
                    .'. Remove them from this activity, or correct the attendance.',
            ]);
        }

        foreach ($labourIds as $position => $labourId) {
            $labour = $present[$labourId];
            $item->labours()->create([
                'labour_id' => $labourId,
                'labour_group_id' => $labour['labour_group_id'],
                'contractor_id' => $labour['contractor_id'],
                'quantity' => 1,
                'sort_order' => $position + 1,
            ]);
        }
    }

    /** The form sends itself in the background, so that a problem leaves everything on the screen, photos included. */
    private function saved(Request $request, string $url, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json(['redirect' => $url]);
        }

        return redirect($url)->with('success', $message);
    }

    private function notSaved(Request $request, Throwable $exception, string $message): RedirectResponse|JsonResponse
    {
        $refused = $exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500;
        $message = $refused && $exception->getMessage() !== '' ? $exception->getMessage() : $message;

        return $request->expectsJson()
            ? response()->json(['message' => $message], $refused ? $exception->getStatusCode() : 500)
            : back()->withInput()->with('error', $message);
    }

    /** The form sends the chosen labour of a work as "12,15,40". */
    public static function labourIds(array $work): array
    {
        $ids = $work['labour_ids'] ?? [];

        return collect(is_string($ids) ? explode(',', $ids) : $ids)->filter()->values()->all();
    }

    private function validatePayload(
        Request $request,
        bool $updating = false
    ): array {
        if (is_array($request->input('works'))) {
            $request->merge(['works' => collect($request->input('works'))
                ->map(fn ($work) => is_array($work) ? ['labour_ids' => self::labourIds($work)] + $work : $work)
                ->all()]);
        }

        return $request->validate([
            'project_id' => [
                'required',
                'integer',
                'exists:projects,id',
            ],

            'work_date' => [
                'required',
                'date',
            ],

            'remarks' => [
                'nullable',
                'string',
                'max:3000',
            ],

            'works' => [
                'required',
                'array',
                'min:1',
                'max:50',
            ],

            'works.*.id' => [
                $updating ? 'nullable' : 'prohibited',
                'integer',
                'exists:work_done_items,id',
            ],

            'works.*.work_stage_id' => [
                'nullable',
                'integer',
                'exists:work_stages,id',
            ],

            'works.*.activity_division_id' => [
                'nullable',
                'integer',
                'exists:activity_divisions,id',
            ],

            'works.*.activity_id' => [
                'nullable',
                'integer',
                'exists:activities,id',
            ],

            'works.*.bible_operation_id' => ['required', 'integer', 'exists:work_done_bible_operations,id'],

            'works.*.work_activity_id' => [
                'nullable',
                'integer',
                'exists:work_activities,id',
            ],

            'works.*.activity_mapping_id' => [
                'nullable',
                'integer',
                'exists:activity_mappings,id',
            ],

            'works.*.contractor_id' => [
                'nullable',
                'integer',
                'exists:contractors,id',
            ],

            'works.*.project_block_id' => [
                'nullable',
                'integer',
                'exists:project_blocks,id',
            ],

            'works.*.project_floor_id' => [
                'nullable',
                'integer',
                'exists:project_floors,id',
            ],

            'works.*.project_unit_id' => [
                'nullable',
                'integer',
                'exists:project_units,id',
            ],

            'works.*.project_room_id' => [
                'nullable',
                'integer',
                'exists:project_rooms,id',
            ],

            'works.*.project_subspace_id' => [
                'nullable',
                'integer',
                'exists:project_subspaces,id',
            ],

            'works.*.quantity_completed' => [
                'required',
                'numeric',
                'gt:0',
            ],

            'works.*.unit' => [
                'nullable',
                'string',
                'max:50',
            ],

            'works.*.progress_percentage' => [
                'nullable',
                'numeric',
                'between:0,100',
            ],

            'works.*.execution_status' => [
                'required',
                'string',
                'in:' . implode(
                    ',',
                    self::EXECUTION_STATUSES
                ),
            ],

            'works.*.remarks' => [
                'nullable',
                'string',
                'max:3000',
            ],

            'works.*.material_consumed_ids' => [
                'nullable',
                'array',
                'max:100',
            ],

            'works.*.material_consumed_ids.*' => [
                'integer',
                'exists:material_consumeds,id',
            ],

            'works.*.labour_ids' => ['nullable', 'array', 'max:500'],
            'works.*.labour_ids.*' => ['integer'],
            'works.*.machinery_used' => ['sometimes', 'array', 'max:100'],
            'works.*.machinery_used.*.equipment_name' => ['required', 'string', 'max:200'],
            'works.*.machinery_used.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'works.*.machinery_used.*.operating_hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'works.*.materials_used' => ['sometimes', 'array', 'max:100'],
            'works.*.materials_used.*.stock_key' => ['required', 'string', 'max:255'],
            'works.*.materials_used.*.quantity' => ['required', 'numeric', 'gt:0'],

            'works.*.photos' => [
                'nullable',
                'array',
                'max:30',
            ],

            'works.*.photos.*.file' => [
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],

            'works.*.photos.*.photo_type' => [
                'nullable',
                'string',
                'in:' . implode(
                    ',',
                    self::PHOTO_TYPES
                ),
            ],

            'works.*.photos.*.caption' => [
                'nullable',
                'string',
                'max:500',
            ],

            'works.*.remove_photo_ids' => [
                'nullable',
                'array',
            ],

            'works.*.remove_photo_ids.*' => [
                'integer',
                'exists:dpr_work_photos,id',
            ],
        ], [
            'works.required' =>
                'Add at least one Work Activity.',

            'works.min' =>
                'Add at least one Work Activity.',

            'works.*.quantity_completed.gt' =>
                'Quantity completed must be greater than zero.',

            'works.*.progress_percentage.between' =>
                'Progress percentage must be between 0 and 100.',

            'works.*.photos.*.file.max' =>
                'Each Work Done photo may be up to 10 MB.',
        ], [
            'works.*.bible_operation_id' => 'work operation',
            'works.*.quantity_completed' => 'quantity completed',
            'works.*.progress_percentage' => 'execution progress',
            'works.*.execution_status' => 'execution status',
            'works.*.photos.*.file' => 'photo',
        ]);
    }

    /**
     * Cross-field validation Laravel rules cannot express cleanly.
     */
    private function validateWorks(
        array $works,
        int $projectId,
        string $workDate,
        int $engineerId,
        ?int $headerId = null
    ): void {
        $errors = [];

        foreach ($works as $index => $work) {
            $prefix = "works.{$index}";

            // Bible V5 eligibility is enforced on the server, not trusted from the dropdown.
            $bibleId = (int) ($work['bible_operation_id'] ?? 0);
            if (!$bibleId || !$this->isBibleOperationEligible($projectId, $bibleId)) {
                $errors["{$prefix}.bible_operation_id"][] = 'Select an available physical work operation for this project.';
            }

            if (! empty($work['work_activity_id'])) {
                $canonicalActivity = WorkActivity::query()
                    ->find($work['work_activity_id']);

                if (! $canonicalActivity
                    || ! $canonicalActivity->is_active
                    || ! $canonicalActivity->is_selectable) {
                    $errors["{$prefix}.work_activity_id"][] =
                        'Select an active Work Activity from the Work Execution Master.';
                }
            }


            if (
                ! empty($work['id'])
                && $headerId
            ) {
                $belongsToHeader =
                    WorkDoneItem::query()
                        ->whereKey($work['id'])
                        ->where(
                            'work_done_header_id',
                            $headerId
                        )
                        ->exists();

                if (! $belongsToHeader) {
                    $errors["{$prefix}.id"][] =
                        'Invalid Work Activity.';
                }
            }

            if (
                ! empty($work['project_block_id'])
                && ! ProjectBlock::query()
                    ->whereKey(
                        $work['project_block_id']
                    )
                    ->where(
                        'project_id',
                        $projectId
                    )
                    ->exists()
            ) {
                $errors["{$prefix}.project_block_id"][] =
                    'The selected Block does not belong to the selected Project.';
            }

            if (! empty($work['project_floor_id'])) {
                $floorQuery =
                    ProjectFloor::query()
                        ->whereKey(
                            $work['project_floor_id']
                        )
                        ->where(
                            'project_id',
                            $projectId
                        );

                if (! empty($work['project_block_id'])) {
                    $floorQuery->where(
                        'project_block_id',
                        $work['project_block_id']
                    );
                }

                if (! $floorQuery->exists()) {
                    $errors["{$prefix}.project_floor_id"][] =
                        'The selected Floor does not belong to the selected Project/Block.';
                }
            }

            if (! empty($work['project_unit_id'])) {
                $unitQuery =
                    ProjectUnit::query()
                        ->whereKey(
                            $work['project_unit_id']
                        )
                        ->where(
                            'project_id',
                            $projectId
                        );

                if (! empty($work['project_floor_id'])) {
                    $unitQuery->where(
                        'project_floor_id',
                        $work['project_floor_id']
                    );
                }

                if (! $unitQuery->exists()) {
                    $errors["{$prefix}.project_unit_id"][] =
                        'The selected Unit does not belong to the selected Project/Floor.';
                }
            }

            if (! empty($work['project_room_id'])) {
                $roomQuery =
                    ProjectRoom::query()
                        ->whereKey(
                            $work['project_room_id']
                        );

                if (! empty($work['project_unit_id'])) {
                    $roomQuery->where(
                        'project_unit_id',
                        $work['project_unit_id']
                    );
                }

                if (! $roomQuery->exists()) {
                    $errors["{$prefix}.project_room_id"][] =
                        'The selected Room does not belong to the selected Unit.';
                }
            }

            if (! empty($work['project_subspace_id'])) {
                $subspaceQuery =
                    ProjectSubspace::query()
                        ->whereKey(
                            $work['project_subspace_id']
                        );

                if (! empty($work['project_room_id'])) {
                    $subspaceQuery->where(
                        'project_room_id',
                        $work['project_room_id']
                    );
                }

                if (! $subspaceQuery->exists()) {
                    $errors["{$prefix}.project_subspace_id"][] =
                        'The selected Sub-space does not belong to the selected Room.';
                }
            }

            if (! empty($work['activity_mapping_id'])) {
                $mapping = ActivityMapping::query()
                    ->find(
                        $work['activity_mapping_id']
                    );

                if (
                    $mapping
                    && ! empty($mapping->activity_id)
                    && ! empty($work['activity_id'])
                    && (int) $mapping->activity_id
                        !== (int) $work['activity_id']
                ) {
                    $errors["{$prefix}.activity_mapping_id"][] =
                        'The selected Activity Mapping does not match the selected Activity.';
                }

                if (
                    $mapping
                    && ! empty($work['activity_division_id'])
                    && ! empty(
                        $mapping->activity_division_id
                    )
                    && (int) $mapping->activity_division_id
                        !== (int) $work['activity_division_id']
                ) {
                    $errors["{$prefix}.activity_mapping_id"][] =
                        'The selected Activity Mapping does not match the selected Activity Division.';
                }
            }

            foreach (
                collect(
                    $work['material_consumed_ids'] ?? []
                )
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                as $materialConsumedId
            ) {
                $materialConsumed =
                    MaterialConsumed::query()
                        ->find($materialConsumedId);

                if (! $materialConsumed) {
                    continue;
                }

                if (
                    (int) $materialConsumed->project_id
                    !== $projectId
                ) {
                    $errors["{$prefix}.material_consumed_ids"][] =
                        'A selected Material Consumed record belongs to a different Project.';
                    continue;
                }

                if (
                    optional(
                        $materialConsumed->consumed_date
                    )->format('Y-m-d')
                    !== $workDate
                ) {
                    $errors["{$prefix}.material_consumed_ids"][] =
                        'A selected Material Consumed record belongs to a different Date.';
                    continue;
                }

                if (
                    $this->isEngineer()
                    && (int) $materialConsumed->user_id
                        !== $engineerId
                ) {
                    $errors["{$prefix}.material_consumed_ids"][] =
                        'A selected Material Consumed record belongs to another Engineer.';
                    continue;
                }

                $currentWorkItemId =
                    ! empty($work['id'])
                        ? (int) $work['id']
                        : null;

                if (
                    $materialConsumed->work_done_item_id
                    && (int) $materialConsumed->work_done_item_id
                        !== $currentWorkItemId
                ) {
                    $errors["{$prefix}.material_consumed_ids"][] =
                        'A selected Material Consumed record is already linked to another Work Activity.';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(
                $errors
            );
        }
    }

    private function bibleOperationUnit(int $operationId): ?string
    {
        return DB::table('work_done_bible_operations')->where('id', $operationId)->value('uom');
    }

    /** Match the approved-operation endpoint's effective template/project policy. */
    private function isBibleOperationEligible(int $projectId, int $operationId): bool
    {
        $assignment = DB::table('work_done_bible_project_type_assignments')
            ->where('project_id', $projectId)->first();
        // Unassigned projects use the active PHYSICAL catalogue by default.

        return DB::table('work_done_bible_operations as o')
            ->leftJoin('work_done_bible_template_operations as t', function ($join) use ($assignment) {
                $join->on('t.operation_id', '=', 'o.id')
                    ->where('t.project_type_id', '=', $assignment->bible_project_type_id ?? -1);
            })
            ->leftJoin('work_done_bible_project_applicabilities as a', function ($join) use ($projectId) {
                $join->on('a.operation_id', '=', 'o.id')->where('a.project_id', '=', $projectId);
            })
            ->where('o.id', $operationId)
            ->where('o.is_active', 1)
            ->where('o.record_type', 'PHYSICAL')
            ->where(function ($q) {
                $q->where(function ($p) {
                    $p->whereNotNull('a.id')->where('a.is_enabled', 1)
                        ->whereIn('a.applicability', ['Applicable', 'Optional']);
                })->orWhere(function ($p) {
                    $p->whereNull('a.id')->where(function ($t) {
                        $t->whereNull('t.id')
                            ->orWhere('t.review_status', '!=', 'Approved')
                            ->orWhere('t.is_enabled', 1);
                    });
                });
            })->exists();
    }

    private function workItemAttributes(
        array $workData,
        int $sortOrder
    ): array {
        return [
            'dpr_id' => null,
            'bible_operation_id' => (int) $workData['bible_operation_id'],

            'work_stage_id' =>
                $workData['work_stage_id'] ?? null,

            'activity_division_id' =>
                $workData['activity_division_id']
                ?? null,

            'activity_id' =>
                ! empty($workData['activity_id'])
                    ? (int) $workData['activity_id']
                    : null,

            'work_activity_id' =>
                ! empty($workData['work_activity_id'])
                    ? (int) $workData['work_activity_id']
                    : null,

            'activity_mapping_id' =>
                $workData['activity_mapping_id']
                ?? null,

            'contractor_id' =>
                $workData['contractor_id'] ?? null,

            'project_block_id' =>
                $workData['project_block_id'] ?? null,

            'project_floor_id' =>
                $workData['project_floor_id'] ?? null,

            'project_unit_id' =>
                $workData['project_unit_id'] ?? null,

            'project_room_id' =>
                $workData['project_room_id'] ?? null,

            'project_subspace_id' =>
                $workData['project_subspace_id']
                ?? null,

            'quantity_completed' =>
                $workData['quantity_completed'],

            'unit' =>
                $this->nullableTrim(
                    $this->bibleOperationUnit((int) $workData['bible_operation_id'])
                ),

            'progress_percentage' =>
                $workData['progress_percentage']
                ?? null,

            'execution_status' =>
                $workData['execution_status']
                ?? 'In Progress',

            'remarks' =>
                $this->nullableTrim(
                    $workData['remarks'] ?? null
                ),

            'sort_order' => $sortOrder,
        ];
    }

    /**
     * Link existing Material Consumed header records to this Work Activity.
     */
    private function linkMaterialConsumptions(
        WorkDoneItem $workItem,
        array $materialConsumedIds,
        int $projectId,
        string $workDate,
        int $engineerId,
        bool $allowCurrentlyLinkedToItem = false
    ): void {
        $selectedIds = collect($materialConsumedIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        /*
         * Unlink old material records which were removed from this activity.
         */
        MaterialConsumed::query()
            ->where(
                'work_done_item_id',
                $workItem->id
            )
            ->when(
                $selectedIds->isNotEmpty(),
                fn (Builder $query) =>
                    $query->whereNotIn(
                        'id',
                        $selectedIds
                    )
            )
            ->update([
                'work_done_item_id' => null,
            ]);

        if ($selectedIds->isEmpty()) {
            return;
        }

        $query = MaterialConsumed::query()
            ->whereIn('id', $selectedIds)
            ->where('project_id', $projectId)
            ->whereDate('consumed_date', $workDate);

        if ($this->isEngineer()) {
            $query->where(
                'user_id',
                $engineerId
            );
        }

        $query->where(
            function (Builder $builder) use (
                $workItem,
                $allowCurrentlyLinkedToItem
            ) {
                $builder->whereNull(
                    'work_done_item_id'
                );

                if ($allowCurrentlyLinkedToItem) {
                    $builder->orWhere(
                        'work_done_item_id',
                        $workItem->id
                    );
                }
            }
        );

        $eligibleIds = $query
            ->pluck('id');

        if (
            $eligibleIds->count()
            !== $selectedIds->count()
        ) {
            throw ValidationException::withMessages([
                'works' =>
                    'One or more selected Material Consumed records are no longer available for this Work Activity.',
            ]);
        }

        MaterialConsumed::query()
            ->whereIn('id', $eligibleIds)
            ->update([
                'work_done_item_id' =>
                    $workItem->id,
            ]);
    }

    private function storeWorkPhotos(
        Request $request,
        WorkDoneItem $workItem,
        int $workIndex,
        array &$storedPaths
    ): void {
        $photoRows =
            $request->input(
                "works.{$workIndex}.photos",
                []
            );

        $uploadedPhotos =
            $request->file(
                "works.{$workIndex}.photos",
                []
            );

        if (! is_array($uploadedPhotos)) {
            return;
        }

        $workItem->loadMissing([
            'header.project',
            'header.engineer',
            'activity',
            'activityMapping',
            'workActivity',
        ]);

        $projectName =
            $workItem->header
                ?->project
                ?->project_name
            ?? 'Project';

        $activityName =
            $workItem->activity_name
            ?? 'Work';

        $engineerName =
            $workItem->header
                ?->engineer
                ?->name
            ?? auth()->user()?->name
            ?? 'Engineer';

        $datePart =
            $workItem->header
                ?->work_date
                ?->format('Ymd')
            ?? now()->format('Ymd');

        $timePart = now()->format('His');

        $sequence =
            $workItem->photos()->count() + 1;

        foreach (
            $uploadedPhotos
            as $photoIndex => $fileData
        ) {
            $file = is_array($fileData)
                ? ($fileData['file'] ?? null)
                : null;

            if (! $file) {
                continue;
            }

            $metadata =
                $photoRows[$photoIndex]
                ?? [];

            $photoType =
                $this->normalizePhotoType(
                    $metadata['photo_type']
                    ?? 'Completed Work'
                );

            $caption =
                $this->nullableTrim(
                    $metadata['caption']
                    ?? null
                );

            $extension = strtolower(
                $file->getClientOriginalExtension()
                ?: $file->extension()
                ?: 'jpg'
            );

            $filename = implode('-', [
                $this->filenamePart(
                    $projectName,
                    50
                ),

                $this->filenamePart(
                    $activityName,
                    60
                ),

                $this->filenamePart(
                    $photoType,
                    35
                ),

                $this->filenamePart(
                    $engineerName,
                    40
                ),

                $datePart,

                $timePart,

                str_pad(
                    (string) $sequence,
                    3,
                    '0',
                    STR_PAD_LEFT
                ),
            ]) . '.' . $extension;

            $directory = implode('/', [
                'work-done-v2',
                'project-'
                    . $workItem->header->project_id,
                'header-'
                    . $workItem->work_done_header_id,
                'work-item-'
                    . $workItem->id,
            ]);

            $path = $file->storeAs(
                $directory,
                $filename,
                'public'
            );

            $storedPaths[] = $path;

            DprWorkPhoto::create([
                'dpr_work_item_id' => null,
                'work_done_item_id' =>
                    $workItem->id,

                'uploaded_by' =>
                    auth()->id(),

                'photo_type' =>
                    $photoType,

                'file_path' =>
                    $path,

                'original_name' =>
                    $file->getClientOriginalName(),

                'mime_type' =>
                    $file->getMimeType(),

                'file_size' =>
                    $file->getSize(),

                'caption' =>
                    $caption,

                'sort_order' =>
                    $sequence,
            ]);

            $sequence++;
        }
    }

    /** The Work Activities the form opens with: what was typed before an error, what is saved, or one empty activity. */
    private function formWorks(?WorkDoneHeader $workDone = null): array
    {
        $items = $workDone?->items->whereNull('dpr_id')->values() ?? collect();
        $rows = fn (string $table) => DB::table($table)
            ->whereIn('work_done_item_id', $items->pluck('id'))
            ->orderBy('sort_order')
            ->get()
            ->groupBy('work_done_item_id');
        $materials = $rows('work_done_reported_materials');
        $machinery = $rows('work_done_item_machinery');

        $saved = $items->map(fn (WorkDoneItem $item): array => $item->only([
            'id', 'bible_operation_id', 'work_stage_id', 'activity_division_id', 'activity_id', 'work_activity_id',
            'activity_mapping_id', 'contractor_id', 'project_block_id', 'project_floor_id', 'project_unit_id',
            'project_room_id', 'project_subspace_id', 'quantity_completed', 'unit', 'progress_percentage',
            'execution_status', 'remarks',
        ]) + [
            'materials_used' => $materials->get($item->id, collect())
                ->map(fn ($row): array => ['stock_key' => $row->stock_key, 'quantity' => (float) $row->quantity_reported])->all(),
            'machinery_used' => $machinery->get($item->id, collect())
                ->map(fn ($row): array => ['equipment_name' => $row->equipment_name, 'quantity' => $row->quantity, 'operating_hours' => $row->operating_hours])->all(),
            'labour_ids' => $item->labours->pluck('labour_id')->filter()->all(),
        ])->all();

        $works = collect(old('works', $saved ?: [[]]))->values();

        return [
            'works' => $works,
            'labourNames' => Labour::withTrashed()
                ->whereKey($works->flatMap(fn ($work): array => self::labourIds($work))->unique())
                ->pluck('full_name', 'id'),
            // Entries made before labour was chosen by name.
            'labourCounts' => $items->mapWithKeys(fn (WorkDoneItem $item): array => [
                $item->id => $item->labours->whereNull('labour_id')->isEmpty() ? '' : implode(', ', $item->labour_by_trade),
            ])->filter(),
        ];
    }

    private function formData(
        ?int $projectId = null,
        ?string $workDate = null,
        ?int $engineerId = null,
        ?int $headerId = null
    ): array {
        $materialQuery = MaterialConsumed::query()
            ->with([
                'items.materialType',
                'items.brand',
                'items.specification',
                'items.grade',
                'items.unit',
            ])
            ->whereNull('work_done_item_id');

        if ($projectId) {
            $materialQuery->where(
                'project_id',
                $projectId
            );
        }

        if ($workDate) {
            $materialQuery->whereDate(
                'consumed_date',
                $workDate
            );
        }

        if ($engineerId) {
            $materialQuery->where(
                'user_id',
                $engineerId
            );
        }

        if ($headerId) {
            $itemIds =
                WorkDoneItem::query()
                    ->where(
                        'work_done_header_id',
                        $headerId
                    )
                    ->pluck('id');

            $materialQuery->orWhereIn(
                'work_done_item_id',
                $itemIds
            );
        }

        return [
            'projects' =>
                $this->availableProjects(),

            'workStages' =>
                WorkStage::query()
                    ->where('is_active', true)
                    ->orderBy('sequence')
                    ->orderBy('name')
                    ->get(),

            'activityDivisions' =>
                ActivityDivision::query()
                    ->where('is_active', true)
                    ->orderBy('sequence')
                    ->get(),

            'activities' =>
                Activity::query()
                    ->where('is_active', true)
                    ->orderBy('activity_name')
                    ->get(),

            'activityMappings' =>
                ActivityMapping::query()
                    ->with('division')
                    ->where('is_active', true)
                    ->orderBy('activity_name')
                    ->get(),

            'contractors' =>
                Contractor::query()
                    ->where('status', 1)
                    ->orderBy('contractor_name')
                    ->get(),

            'projectBlocks' =>
                ProjectBlock::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(),

            'projectFloors' =>
                ProjectFloor::query()
                    ->where('is_active', true)
                    ->orderBy('sequence')
                    ->orderBy('name')
                    ->get(),

            'projectUnits' =>
                ProjectUnit::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(),

            'projectRooms' =>
                ProjectRoom::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(),

            'projectSubspaces' =>
                ProjectSubspace::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(),

            'materialConsumptions' =>
                $materialQuery
                    ->orderByDesc('consumed_date')
                    ->orderByDesc('id')
                    ->get(),

            'photoTypes' =>
                self::PHOTO_TYPES,

            'executionStatuses' =>
                self::EXECUTION_STATUSES,
        ];
    }

    private function availableProjects()
    {
        if ($this->isEngineer()) {
            return auth()->user()
                ->projects()
                ->whereNotIn(
                    'projects.status',
                    [
                        'Completed',
                        'Handed Over',
                        'Closed',
                    ]
                )
                ->orderBy('project_name')
                ->get();
        }

        return Project::query()
            ->whereNotIn(
                'status',
                [
                    'Completed',
                    'Handed Over',
                    'Closed',
                ]
            )
            ->orderBy('project_name')
            ->get();
    }

    private function headerRelationships(): array
    {
        return [
            'project',
            'engineer',

            'items' => fn ($itemQuery) =>
                $itemQuery
                    ->orderBy('sort_order')
                    ->orderBy('id'),

            'items.dpr',
            'items.workStage',
            'items.activityDivision',
            'items.activity',
            'items.workActivity',
            'items.activityMapping.division',
            'items.contractor',

            'items.block',
            'items.floor',
            'items.unitLocation',
            'items.room',
            'items.subspace',

            'items.bibleOperation',
            'items.labours.labour.designationRole',
            'items.labours.labourGroup',
            'items.labours.designationRole',
            'items.labours.contractor',

            'items.materialConsumptions.items.materialType',
            'items.materialConsumptions.items.brand',
            'items.materialConsumptions.items.specification',
            'items.materialConsumptions.items.grade',
            'items.materialConsumptions.items.unit',

            'items.photos.uploader',
        ];
    }

    private function ensureHeaderAccess(
        WorkDoneHeader $header
    ): void {
        if (! $this->isEngineer()) {
            return;
        }

        abort_unless(
            (int) $header->user_id
                === (int) auth()->id(),
            403,
            'Unauthorized Work Done access.'
        );
    }

    private function ensureProjectAccess(
        int $projectId
    ): void {
        if (! $this->isEngineer()) {
            return;
        }

        $hasAccess = auth()->user()
            ->projects()
            ->where(
                'projects.id',
                $projectId
            )
            ->exists();

        abort_unless(
            $hasAccess,
            403,
            'You are not assigned to this project.'
        );
    }

    private function auditHeaderValues(
        WorkDoneHeader $header
    ): array {
        $header->loadMissing(
            $this->headerRelationships()
        );

        return [
            'id' => $header->id,

            'project_id' =>
                $header->project_id,

            'project_name' =>
                $header->project?->project_name,

            'user_id' =>
                $header->user_id,

            'engineer' =>
                $header->engineer?->name,

            'work_date' =>
                $header->work_date?->format(
                    'Y-m-d'
                ),

            'status' =>
                $header->status,

            'remarks' =>
                $header->remarks,

            'works' =>
                $header->items
                    ->map(
                        fn (WorkDoneItem $item) => [
                            'id' =>
                                $item->id,

                            'dpr_id' =>
                                $item->dpr_id,

                            'work_stage_id' =>
                                $item->work_stage_id,

                            'activity_division_id' =>
                                $item->activity_division_id,

                            'activity_id' =>
                                $item->activity_id,

                            'work_activity_id' =>
                                $item->work_activity_id,

                            'activity_name' =>
                                $item->activity_name,

                            'activity_mapping_id' =>
                                $item->activity_mapping_id,

                            'location' =>
                                $item->location_path,

                            'contractor_id' =>
                                $item->contractor_id,

                            'quantity_completed' =>
                                $item->quantity_completed,

                            'unit' =>
                                $item->unit,

                            'progress_percentage' =>
                                $item->progress_percentage,

                            'execution_status' =>
                                $item->execution_status,

                            'remarks' =>
                                $item->remarks,

                            'labour' =>
                                $item->labour_by_trade,

                            'material_consumed_ids' =>
                                $item
                                    ->materialConsumptions
                                    ->pluck('id')
                                    ->values()
                                    ->all(),

                            'photo_ids' =>
                                $item
                                    ->photos
                                    ->pluck('id')
                                    ->values()
                                    ->all(),
                        ]
                    )
                    ->values()
                    ->all(),
        ];
    }

    private function normalizePhotoType(
        mixed $photoType
    ): string {
        $photoType = trim(
            (string) $photoType
        );

        return in_array(
            $photoType,
            self::PHOTO_TYPES,
            true
        )
            ? $photoType
            : 'Other';
    }

    private function filenamePart(
        string $value,
        int $maxLength
    ): string {
        $slug = Str::slug(
            Str::limit(
                trim($value),
                $maxLength,
                ''
            ),
            '-'
        );

        return $slug !== ''
            ? $slug
            : 'NA';
    }

    private function deleteStoredPaths(
        array $paths
    ): void {
        $paths = collect($paths)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($paths !== []) {
            Storage::disk('public')
                ->delete($paths);
        }
    }

    private function nullableTrim(
        mixed $value
    ): ?string {
        if ($value === null) {
            return null;
        }

        $trimmed = trim(
            (string) $value
        );

        return $trimmed === ''
            ? null
            : $trimmed;
    }

    private function formatQuantity(
        mixed $quantity
    ): string {
        $formatted = number_format(
            (float) $quantity,
            3,
            '.',
            ''
        );

        return rtrim(
            rtrim(
                $formatted,
                '0'
            ),
            '.'
        );
    }

    private function isEngineer(): bool
    {
        return auth()->user()?->role?->name
            === 'Engineer';
    }
}
