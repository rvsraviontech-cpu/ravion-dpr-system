<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\Activity;
use App\Models\ActivityDivision;
use App\Models\Contractor;
use App\Models\MaterialConsumed;
use App\Models\MaterialConsumedItem;
use App\Models\Project;
use App\Models\ProjectBlock;
use App\Models\ProjectFloor;
use App\Models\ProjectRoom;
use App\Models\ProjectSubspace;
use App\Models\ProjectUnit;
use App\Services\MaterialInventoryService;
use App\Support\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class MaterialConsumedController extends Controller
{
    /** Columns that together say which material it is. */
    private const MATERIAL = [
        'material_type_id', 'material_variant_id', 'brand_master_id', 'material_specification_id', 'material_grade_id', 'unit_master_id',
    ];

    private const PLACES = [
        'project_block_id' => ProjectBlock::class,
        'project_floor_id' => ProjectFloor::class,
        'project_unit_id' => ProjectUnit::class,
        'project_room_id' => ProjectRoom::class,
        'project_subspace_id' => ProjectSubspace::class,
    ];

    public function __construct(private MaterialInventoryService $inventory) {}

    public function index(Request $request): View
    {
        $query = MaterialConsumed::query()
            ->with($this->consumptionRelationships());

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->integer('project_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('consumed_date')) {
            $query->whereDate('consumed_date', $request->input('consumed_date'));
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());

            $query->where(function (Builder $builder) use ($search) {
                $builder
                    ->where('remarks', 'like', "%{$search}%")
                    ->orWhereHas('project', fn (Builder $projectQuery) =>
                        $projectQuery
                            ->where('project_name', 'like', "%{$search}%")
                            ->orWhere('project_code', 'like', "%{$search}%")
                    )
                    ->orWhereHas('contractor', fn (Builder $contractorQuery) =>
                        $contractorQuery->where('contractor_name', 'like', "%{$search}%")
                    )
                    ->orWhereHas('items.materialType', fn (Builder $typeQuery) =>
                        $typeQuery->where('material_type_name', 'like', "%{$search}%")
                    )
                    ->orWhereHas('items.brand', fn (Builder $brandQuery) =>
                        $brandQuery->where('brand_name', 'like', "%{$search}%")
                    )
                    ->orWhereHas('items.specification', fn (Builder $specificationQuery) =>
                        $specificationQuery->where('specification_name', 'like', "%{$search}%")
                    )
                    ->orWhereHas('items.grade', fn (Builder $gradeQuery) =>
                        $gradeQuery->where('grade_name', 'like', "%{$search}%")
                    );
            });
        }

        $materialConsumeds = $query
            ->orderByDesc('consumed_date')
            ->orderByDesc('id')
            ->paginate(7)
            ->withQueryString();

        $projects = $this->availableProjects();

        $today = MaterialConsumed::query()->whereDate('consumed_date', today());
        $counts = [
            'today' => (clone $today)->count(),
            'wastage' => $today->where(fn (Builder $entry) => $entry
                ->where('wastage_quantity', '>', 0)
                ->orWhereHas('items', fn (Builder $items) => $items->where('wastage_quantity', '>', 0)))->count(),
        ] + MaterialConsumed::query()->toBase()
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();

        return view('material-consumed.index', compact('materialConsumeds', 'projects', 'counts'));
    }

    public function create(Request $request): View
    {
        return view('material-consumed.form', $this->formData(null, $request->integer('project_id')));
    }

    /**
     * What the entry form needs once project and date are chosen: the stock,
     * what Work Done of that day reports, and what was already entered for it.
     */
    public function projectInventory(Request $request, Project $project): JsonResponse
    {
        abort_unless($this->availableProjects()->contains('id', $project->id), 403, 'You do not have access to this project.');

        $input = $request->validate(['date' => ['nullable', 'date'], 'except' => ['nullable', 'integer']]);
        $date = $input['date'] ?? today()->toDateString();

        $entries = MaterialConsumed::query()
            ->with(['items.materialType', 'items.materialVariant', 'items.specification', 'items.grade', 'items.brand', 'items.unit'])
            ->where('project_id', $project->id)
            ->whereDate('consumed_date', $date)
            ->when($input['except'] ?? null, fn (Builder $query, $id) => $query->whereKeyNot($id))
            ->orderBy('id')
            ->get();

        return response()->json([
            'project_id' => $project->id,
            'inventory' => $this->inventory->projectInventory($project->id)->map(fn (array $row): array => [
                ...collect($row)->only([
                    'stock_key', ...self::MATERIAL, 'material_group', 'available_qty', 'waiting_qty', 'usable_qty', 'last_used_on',
                ])->all(),
                'product_name' => $row['material_type_name'] ?? 'Material',
                'details' => collect([$row['variant_name'], $row['specification_name'], $row['grade_name'], $row['brand_name']])
                    ->filter()->unique()->implode(' · '),
                'unit_name' => $row['unit_label'],
            ])->values(),
            'work_done' => $this->reportedInWorkDone($project->id, $date, $entries),
            'entries' => $entries->map(fn (MaterialConsumed $entry): array => [
                'id' => $entry->id,
                'status' => $entry->status,
                'url' => route('material-consumed.show', $entry),
                'summary' => $entry->items
                    ->map(fn (MaterialConsumedItem $item): string => trim($item->materialType?->material_type_name.' '
                        .formatQuantity($item->quantity_consumed).' '.($item->unit?->unit_code ?: $item->unit?->unit_name)))
                    ->implode(', '),
            ]),
        ]);
    }

    /**
     * Material reported in Work Done of the day that has no consumption entry yet.
     * An engineer sees their own report, which goes into the same DPR as this entry.
     */
    private function reportedInWorkDone(int $projectId, string $date, Collection $entries): Collection
    {
        $entered = $entries->flatMap->items
            ->groupBy(fn (MaterialConsumedItem $item): string => $this->inventory->itemKey($projectId, $item->getAttributes()))
            ->map(fn (Collection $items): float => (float) $items->sum('quantity_consumed'))
            ->all();

        return DB::table('work_done_reported_materials as material')
            ->join('work_done_items as work', 'work.id', '=', 'material.work_done_item_id')
            ->join('work_done_headers as report', 'report.id', '=', 'work.work_done_header_id')
            ->where('report.project_id', $projectId)
            ->whereDate('report.work_date', $date)
            ->when(ProjectAccess::isLimitedToAssignedProjects(), fn ($query) => $query->where('report.user_id', auth()->id()))
            ->orderBy('material.id')
            ->get(['material.stock_key', 'material.quantity_reported', 'work.activity_id', 'work.activity_division_id'])
            ->map(function (object $row) use (&$entered): array {
                $covered = min((float) $row->quantity_reported, $entered[$row->stock_key] ?? 0.0);
                $entered[$row->stock_key] = ($entered[$row->stock_key] ?? 0.0) - $covered;

                return [
                    'stock_key' => $row->stock_key,
                    'quantity' => round((float) $row->quantity_reported - $covered, 3),
                    'activity_id' => $row->activity_id,
                    'activity_division_id' => $row->activity_division_id,
                ];
            })
            ->filter(fn (array $row): bool => $row['quantity'] > 0)
            ->values();
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function show(MaterialConsumed $materialConsumed): View
    {
        $materialConsumed->load($this->consumptionRelationships());

        // While it waits, PMO sees whether the approved stock covers it.
        $stock = $materialConsumed->status === 'Submitted'
            ? $this->inventory->projectInventory($materialConsumed->project_id)->keyBy('stock_key')
            : null;

        return view('material-consumed.show', [
            'materialConsumed' => $materialConsumed,
            'stockOf' => fn (MaterialConsumedItem $item): ?array => $stock?->get(
                $this->inventory->itemKey($materialConsumed->project_id, $item->getAttributes())
            ),
            'notCovered' => $stock
                ? $this->inventory->exceeding($materialConsumed->project_id, $materialConsumed->items, 'book_stock_qty')
                : collect(),
        ]);
    }

    public function edit(MaterialConsumed $materialConsumed): View
    {
        $this->abortUnlessDraft($materialConsumed);

        return view('material-consumed.form', $this->formData($materialConsumed));
    }

    public function update(Request $request, MaterialConsumed $materialConsumed): RedirectResponse
    {
        $this->abortUnlessDraft($materialConsumed);

        return $this->save($request, $materialConsumed);
    }

    private function save(Request $request, ?MaterialConsumed $entry): RedirectResponse
    {
        $validated = $this->validateConsumption($request);
        $this->validateSite($validated, $entry);
        $items = $this->prepareItems($validated, $entry);

        try {
            $saved = DB::transaction(function () use ($validated, $items, $entry): MaterialConsumed {
                if ($entry) {
                    // Someone may have submitted it on another phone since this form was opened.
                    $entry = MaterialConsumed::query()->lockForUpdate()->findOrFail($entry->id);
                    $this->abortUnlessDraft($entry);
                    $entry->load($this->consumptionRelationships());
                }

                $oldValues = $entry ? $this->auditValues($entry) : null;
                $attributes = [
                    'project_id' => (int) $validated['project_id'],
                    'contractor_id' => $validated['contractor_id'] ?? null,
                    'consumed_date' => $validated['consumed_date'],
                    'related_work_output_quantity' => $validated['related_work_output_quantity'] ?? 0,
                    'remarks' => $this->nullableTrim($validated['remarks'] ?? null),
                ];
                foreach (array_keys(self::PLACES) as $field) {
                    $attributes[$field] = $validated[$field] ?? null;
                }

                if ($entry) {
                    $entry->update($attributes);
                    $entry->items()->delete();
                } else {
                    $entry = MaterialConsumed::create($attributes + [
                        'user_id' => auth()->id(),
                        'consumed_time' => now()->format('H:i:s'),
                        'status' => 'Draft',
                    ]);
                }

                $entry->items()->createMany($items);
                $entry->unsetRelations()->load($this->consumptionRelationships());

                AuditHelper::log(
                    'Material Consumed',
                    $oldValues ? 'Updated' : 'Created',
                    'MaterialConsumed',
                    $entry->id,
                    'Material consumption '.($oldValues ? 'updated' : 'created').' with '.count($items).' material item(s).',
                    $oldValues,
                    $this->auditValues($entry)
                );

                return $entry;
            });
        } catch (ValidationException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Unable to save the material consumption. Please try again.');
        }

        $redirect = redirect()->route('material-consumed.show', $saved);

        if (! $request->boolean('submit_now') || ! $request->user()->hasPermission('material_consumed.create')) {
            return $redirect->with('success', 'Material consumption saved as Draft. Submit it when it is complete.');
        }

        $problem = $this->submitEntry($saved);

        return $problem
            ? $redirect->with('error', "Saved as Draft, but not submitted. {$problem}")
            : $redirect->with('success', 'Material consumption submitted for approval.');
    }

    public function submit(MaterialConsumed $materialConsumed): RedirectResponse
    {
        $problem = $this->submitEntry($materialConsumed);

        return $problem
            ? back()->with('error', $problem)
            : back()->with('success', 'Material consumption submitted for approval.');
    }

    /** Returns what went wrong, or null when it was submitted. */
    private function submitEntry(MaterialConsumed $materialConsumed): ?string
    {
        return $this->changeStatus($materialConsumed, 'Draft', 'Only Draft material consumption entries can be submitted.', function (MaterialConsumed $entry): void {
            if ($entry->items->isEmpty() && empty($entry->material_id)) {
                throw ValidationException::withMessages(['items' => 'Add at least one material before submission.']);
            }

            // Received material may be reported as used before PMO has approved its receipt.
            $over = $this->inventory->exceeding($entry->project_id, $entry->items, 'usable_qty');
            if ($over->isNotEmpty()) {
                throw ValidationException::withMessages(['items' => $over->map(fn (array $row): string => "{$row['label']}: "
                    .$this->quantity($row['taken'], $row).' used, but only '.$this->quantity(max(0, $row['usable_qty']), $row).' is in stock.')->implode(' ')
                    .' If more reached the site, enter it in Material Received first.']);
            }

            $entry->update([
                'status' => 'Submitted',
                'submitted_at' => now(),
                'return_reason' => null,
                'returned_by' => null,
                'returned_at' => null,
            ]);

            $this->logStatus($entry, 'Submitted', 'Material consumption submitted for approval.', 'Draft');
        });
    }

    public function approve(MaterialConsumed $materialConsumed): RedirectResponse
    {
        $problem = $this->changeStatus($materialConsumed, 'Submitted', 'Only Submitted material consumption entries can be approved.', function (MaterialConsumed $entry): void {
            // The stock register counts approved receipts only, so it would go below zero.
            $over = $this->inventory->exceeding($entry->project_id, $entry->items, 'book_stock_qty');
            if ($over->isNotEmpty()) {
                throw ValidationException::withMessages(['items' => 'Not approved. '.$over->map(fn (array $row): string => "{$row['label']}: "
                    .$this->quantity($row['taken'], $row).' used, but only '.$this->quantity(max(0, $row['book_stock_qty']), $row).' is in approved stock'
                    .($row['waiting_qty'] > 0 ? ' and '.$this->quantity($row['waiting_qty'], $row).' waits in Material Received. Approve that receipt first.' : '. Send this entry back for correction.'))->implode(' ')]);
            }

            $entry->update(['status' => 'Approved', 'approved_by' => auth()->id(), 'approved_at' => now()]);

            $this->logStatus($entry, 'Approved', 'Material consumption approved.', 'Submitted');
        });

        return $problem
            ? back()->with('error', $problem)
            : back()->with('success', 'Material consumption approved. The quantities are out of stock.');
    }

    /** Send a Submitted entry back to the site for correction. Its quantities are free again. */
    public function sendBack(Request $request, MaterialConsumed $materialConsumed): RedirectResponse
    {
        $reason = trim($request->validate([
            'return_reason' => ['required', 'string', 'max:1000'],
        ], ['return_reason.required' => 'Write what needs to be corrected.'])['return_reason']);

        $problem = $this->changeStatus($materialConsumed, 'Submitted', 'Only Submitted material consumption entries can be sent back.', function (MaterialConsumed $entry) use ($reason): void {
            $entry->update([
                'status' => 'Draft',
                'submitted_at' => null,
                'return_reason' => $reason,
                'returned_by' => auth()->id(),
                'returned_at' => now(),
            ]);

            $this->logStatus($entry, 'Returned', 'Material consumption sent back for correction: '.$reason, 'Submitted');
        });

        return $problem
            ? back()->with('error', $problem)
            : back()->with('success', 'Sent back to the site for correction.');
    }

    /** Runs a step on the locked entry. Returns what went wrong, or null. */
    private function changeStatus(MaterialConsumed $materialConsumed, string $from, string $otherwise, callable $step): ?string
    {
        try {
            DB::transaction(function () use ($materialConsumed, $from, $otherwise, $step): void {
                // One at a time per project, so that two entries cannot take the same stock.
                Project::query()->whereKey($materialConsumed->project_id)->lockForUpdate()->firstOrFail();
                $entry = MaterialConsumed::query()->lockForUpdate()->findOrFail($materialConsumed->id);

                if ($entry->status !== $from) {
                    throw ValidationException::withMessages(['status' => $otherwise]);
                }

                $step($entry->load(['items.materialType', 'items.materialVariant', 'items.brand', 'items.specification', 'items.grade', 'items.unit']));
            });
        } catch (ValidationException $exception) {
            return collect($exception->errors())->flatten()->first();
        } catch (Throwable $exception) {
            report($exception);

            return 'Something went wrong and nothing was changed. Please try again.';
        }

        return null;
    }

    private function logStatus(MaterialConsumed $entry, string $action, string $description, string $from): void
    {
        AuditHelper::log(
            'Material Consumed',
            $action,
            'MaterialConsumed',
            $entry->id,
            $description,
            ['status' => $from],
            $entry->only(['status', 'return_reason'])
        );
    }

    private function quantity(float $quantity, array $row): string
    {
        return trim(formatQuantity($quantity).' '.$row['unit']);
    }

    public function destroy(MaterialConsumed $materialConsumed): RedirectResponse
    {
        if ($materialConsumed->status !== 'Draft') {
            return back()->with('error', 'Only Draft material consumption entries can be deleted.');
        }

        $materialConsumed->load($this->consumptionRelationships());
        $oldValues = $this->auditValues($materialConsumed);

        DB::transaction(function () use ($materialConsumed, $oldValues): void {
            $entryId = $materialConsumed->id;
            $materialConsumed->delete();

            AuditHelper::log(
                'Material Consumed',
                'Deleted',
                'MaterialConsumed',
                $entryId,
                'Draft material consumption entry deleted.',
                $oldValues,
                null
            );
        });

        return redirect()
            ->route('material-consumed.index')
            ->with('success', 'Draft material consumption entry deleted successfully.');
    }

    private function abortUnlessDraft(MaterialConsumed $entry): void
    {
        abort_if($entry->status !== 'Draft', 403, 'Only Draft material consumption entries can be edited.');
    }

    private function validateConsumption(Request $request): array
    {
        return $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'project_block_id' => ['nullable', 'integer'],
            'project_floor_id' => ['nullable', 'integer'],
            'project_unit_id' => ['nullable', 'integer'],
            'project_room_id' => ['nullable', 'integer'],
            'project_subspace_id' => ['nullable', 'integer'],
            'contractor_id' => ['nullable', 'integer', 'exists:contractors,id'],
            'consumed_date' => ['required', 'date', 'before_or_equal:today'],
            'related_work_output_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'remarks' => ['nullable', 'string', 'max:3000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.activity_division_id' => ['nullable', 'integer', 'exists:activity_divisions,id'],
            'items.*.activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'items.*.material_type_id' => ['required', 'integer'],
            'items.*.material_variant_id' => ['nullable', 'integer'],
            'items.*.brand_master_id' => ['nullable', 'integer'],
            'items.*.material_specification_id' => ['nullable', 'integer'],
            'items.*.material_grade_id' => ['nullable', 'integer'],
            'items.*.unit_master_id' => ['required', 'integer'],
            'items.*.quantity_consumed' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'items.*.wastage_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.wastage_reason' => ['nullable', 'string', 'max:1000'],
            'items.*.remarks' => ['nullable', 'string', 'max:1000'],
        ], [
            'items.required' => 'Enter the used quantity of at least one material.',
            'consumed_date.before_or_equal' => 'The date cannot be in the future.',
            'items.*.quantity_consumed.required' => 'Enter the used quantity of every material in the list.',
        ]);
    }

    /** The project and the place in it. A draft may stay on a project that has been closed since. */
    private function validateSite(array $validated, ?MaterialConsumed $entry): void
    {
        $projectId = (int) $validated['project_id'];

        if (! $this->availableProjects()->contains('id', $projectId) && $entry?->project_id !== $projectId) {
            throw ValidationException::withMessages(['project_id' => 'Select an active project assigned to your account.']);
        }

        foreach (self::PLACES as $field => $model) {
            if (! empty($validated[$field]) && ! $model::query()->whereKey($validated[$field])->where('project_id', $projectId)->exists()) {
                throw ValidationException::withMessages([$field => 'The selected place does not belong to this project.']);
            }
        }
    }

    /**
     * Item attributes of the entered rows. Only material that the project has received can be used;
     * whether there is enough of it is checked when the entry is submitted.
     *
     * @return array<int, array<string, mixed>>
     */
    private function prepareItems(array $validated, ?MaterialConsumed $entry): array
    {
        $projectId = (int) $validated['project_id'];
        $stock = $this->inventory->projectInventory($projectId)->keyBy('stock_key');
        $saved = $entry && $entry->project_id === $projectId
            ? $entry->items->map(fn (MaterialConsumedItem $item): string => $this->inventory->itemKey($projectId, $item->getAttributes()))->all()
            : [];
        $divisions = Activity::query()
            ->whereIn('id', collect($validated['items'])->pluck('activity_id')->filter())
            ->pluck('activity_division_id', 'id');

        $prepared = [];
        $errors = [];

        foreach (array_values($validated['items']) as $index => $row) {
            $key = $this->inventory->itemKey($projectId, $row);
            $name = $stock->get($key)['material_type_name'] ?? 'Material '.($index + 1);
            $used = round((float) $row['quantity_consumed'], 3);
            $wasted = round((float) ($row['wastage_quantity'] ?? 0), 3);
            $divisionId = $row['activity_division_id'] ?? null;
            $activityId = $row['activity_id'] ?? null;

            if (! $stock->has($key) && ! in_array($key, $saved, true)) {
                $errors["items.{$index}.material_type_id"][] = "{$name} is not in the stock of this project. Enter it in Material Received first.";
            }
            if ($used + $wasted <= 0) {
                $errors["items.{$index}.quantity_consumed"][] = "{$name}: enter the used quantity.";
            }
            if ($wasted > 0 && $this->nullableTrim($row['wastage_reason'] ?? null) === null) {
                $errors["items.{$index}.wastage_reason"][] = "{$name}: write why it was wasted.";
            }
            if ($activityId && $divisionId && (int) $divisions->get($activityId) !== (int) $divisionId) {
                $errors["items.{$index}.activity_id"][] = "{$name}: the selected activity does not belong to the selected division.";
            }

            $prepared[] = [
                ...collect(self::MATERIAL)->mapWithKeys(fn (string $column): array => [$column => ($row[$column] ?? null) ?: null])->all(),
                'activity_id' => $activityId,
                'activity_division_id' => $divisionId ?? ($activityId ? $divisions->get($activityId) : null),
                'quantity_consumed' => $used,
                'wastage_quantity' => $wasted,
                'wastage_reason' => $wasted > 0 ? $this->nullableTrim($row['wastage_reason'] ?? null) : null,
                'remarks' => $this->nullableTrim($row['remarks'] ?? null),
                'sort_order' => $index + 1,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $prepared;
    }

    private function formData(?MaterialConsumed $entry, ?int $projectId = null): array
    {
        $entry?->load($this->consumptionRelationships());
        $projects = $this->availableProjects();
        if ($entry && ! $projects->contains('id', $entry->project_id)) {
            $projects->push($entry->project);
        }
        $projectIds = $projects->pluck('id');
        $places = fn (string $model, string $order = 'name') => $model::query()
            ->where('is_active', true)->whereIn('project_id', $projectIds)->orderBy($order)->orderBy('name')->get();
        $oldItems = old('items');

        return [
            'entry' => $entry,
            'projects' => $projects,
            'chosenProjectId' => $projectId ?: ($projects->count() === 1 ? $projects->first()->id : null),
            'places' => [
                'block' => $places(ProjectBlock::class),
                'floor' => $places(ProjectFloor::class, 'sequence'),
                'unit' => $places(ProjectUnit::class),
                'room' => $places(ProjectRoom::class),
                'subspace' => $places(ProjectSubspace::class),
            ],
            'contractors' => Contractor::query()->where('status', 1)->orderBy('contractor_name')->get(['id', 'contractor_name']),
            'activityDivisions' => ActivityDivision::query()->where('is_active', true)->orderBy('sequence')->orderBy('name')->get(['id', 'name']),
            'activities' => Activity::query()->where('is_active', true)->orderBy('activity_name')->get(['id', 'activity_name', 'activity_division_id']),
            'formItems' => is_array($oldItems)
                ? array_values(array_filter($oldItems, 'is_array'))
                : ($entry?->items ?? collect())->map(fn (MaterialConsumedItem $item): array => [
                    ...$item->only([...self::MATERIAL, 'activity_division_id', 'activity_id', 'wastage_reason', 'remarks']),
                    'quantity_consumed' => (float) $item->quantity_consumed,
                    'wastage_quantity' => (float) $item->wastage_quantity ?: null,
                    // Names, in case the material is no longer in stock at all.
                    'product_name' => $item->materialType?->material_type_name,
                    'details' => $this->details($item),
                    'unit_name' => $item->unit?->unit_code ?: $item->unit?->unit_name,
                ])->values()->all(),
        ];
    }

    private function details(MaterialConsumedItem $item): string
    {
        return collect([
            $item->materialVariant?->display_name, $item->specification?->specification_name, $item->grade?->grade_name, $item->brand?->brand_name,
        ])->filter()->unique()->implode(' · ');
    }

    private function availableProjects()
    {
        $user = auth()->user();

        if (in_array($user->role?->name, ['Admin', 'PMO', 'DGM'], true)) {
            return Project::query()
                ->where('status', 'Active')
                ->orderBy('project_name')
                ->get();
        }

        return $user->projects()
            ->where('status', 'Active')
            ->orderBy('project_name')
            ->get();
    }

    private function consumptionRelationships(): array
    {
        return [
            'project',
            'engineer',
            'approver',
            'returner',
            'block',
            'floor',
            'unit',
            'room',
            'subspace',
            'contractor',
            'items.activityDivision',
            'items.activity',
            'items.materialType.unit',
            'items.materialVariant',
            'items.brand',
            'items.specification',
            'items.grade',
            'items.unit',
            'activityDivision',
            'activity',
            'materialCategory',
            'material',
        ];
    }

    private function auditValues(MaterialConsumed $materialConsumed): array
    {
        return [
            'id' => $materialConsumed->id,
            'project_id' => $materialConsumed->project_id,
            'user_id' => $materialConsumed->user_id,
            'project_block_id' => $materialConsumed->project_block_id,
            'project_floor_id' => $materialConsumed->project_floor_id,
            'project_unit_id' => $materialConsumed->project_unit_id,
            'project_room_id' => $materialConsumed->project_room_id,
            'project_subspace_id' => $materialConsumed->project_subspace_id,
            'contractor_id' => $materialConsumed->contractor_id,
            'consumed_date' => $materialConsumed->consumed_date?->format('Y-m-d'),
            'related_work_output_quantity' => $materialConsumed->related_work_output_quantity,
            'status' => $materialConsumed->status,
            'remarks' => $materialConsumed->remarks,
            'items' => $materialConsumed->items
                ->map(fn ($item) => [
                    'id' => $item->id,
                    'activity_division_id' => $item->activity_division_id,
                    'activity_id' => $item->activity_id,
                    'material_type_id' => $item->material_type_id,
                         'material_variant_id' => $item->material_variant_id,
                    'material_type_name' => $item->materialType?->material_type_name,
                    'brand_master_id' => $item->brand_master_id,
                    'brand_name' => $item->brand?->brand_name,
                    'material_specification_id' => $item->material_specification_id,
                    'specification_name' => $item->specification?->specification_name,
                    'material_grade_id' => $item->material_grade_id,
                    'grade_name' => $item->grade?->grade_name,
                    'quantity_consumed' => $item->quantity_consumed,
                    'wastage_quantity' => $item->wastage_quantity,
                    'unit_master_id' => $item->unit_master_id,
                    'unit_name' => $item->unit?->unit_name,
                    'sort_order' => $item->sort_order,
                    'wastage_reason' => $item->wastage_reason,
                    'remarks' => $item->remarks,
                ])
                ->values()
                ->all(),
        ];
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
