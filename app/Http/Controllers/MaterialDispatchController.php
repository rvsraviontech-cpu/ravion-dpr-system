<?php

namespace App\Http\Controllers;

use App\Models\BrandMaster;
use App\Models\MaterialDispatch;
use App\Models\MaterialDispatchItem;
use App\Models\MaterialRequirement;
use App\Models\MaterialRequirementItem;
use App\Models\MaterialType;
use App\Models\MaterialVariant;
use App\Models\Project;
use App\Models\UnitMaster;
use App\Services\MaterialInventoryService;
use App\Services\MaterialRequirementCancellation;
use App\Services\RequirementSupplyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MaterialDispatchController extends Controller
{
    public function __construct(
        private RequirementSupplyService $supply,
        private MaterialInventoryService $inventory
    ) {}

    /**
     * Display dispatch register.
     */
    public function index(Request $request): View
    {
        $query = MaterialDispatch::query()
            ->with([
                'project',
                'createdBy',
                'dispatchedBy',
            ])
            ->withCount('items')
            ->orderByDesc('dispatch_date')
            ->orderByDesc('id');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($builder) use ($search) {
                $builder
                    ->where('dispatch_number', 'like', "%{$search}%")
                    ->orWhere('project_name', 'like', "%{$search}%")
                    ->orWhere('dispatch_from', 'like', "%{$search}%")
                    ->orWhere('challan_number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhere('vehicle_number', 'like', "%{$search}%");
            });
        }

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->integer('project_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $dispatches = $query->paginate(25)->withQueryString();

        $projects = Project::query()
            ->orderBy('project_name')
            ->get(['id', 'project_code', 'project_name']);

        $statuses = [
            MaterialDispatch::STATUS_DRAFT,
            MaterialDispatch::STATUS_DISPATCHED,
            MaterialDispatch::STATUS_PARTIALLY_RECEIVED,
            MaterialDispatch::STATUS_RECEIVED,
            MaterialDispatch::STATUS_CLOSED,
            MaterialDispatch::STATUS_CANCELLED,
        ];

        return view('material-dispatches.index', compact(
            'dispatches',
            'projects',
            'statuses'
        ));
    }

    /**
     * Show create form.
     */
    public function create(): View
    {
        return view(
            'material-dispatches.create',
            $this->formData()
        );
    }

    /**
     * Store dispatch.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateDispatch($request);

        $dispatch = DB::transaction(function () use ($validated): MaterialDispatch {
            $dispatch = MaterialDispatch::create($this->headerValues($validated) + [
                'dispatch_number' => $this->nextDispatchNumber(),
                'status' => MaterialDispatch::STATUS_DRAFT,
                'created_by' => Auth::id(),
            ]);
            $this->saveItems($dispatch, $validated['items']);

            return $dispatch;
        });

        return redirect()
            ->route('material-dispatches.show', $dispatch)
            ->with('success', 'Dispatch saved as Draft. Tap Dispatch Materials when the vehicle leaves.');
    }

    private function headerValues(array $validated): array
    {
        $project = Project::query()->findOrFail($validated['project_id']);
        $fromSite = $validated['source_type'] === MaterialDispatch::SOURCE_SITE;
        $sourceProject = $fromSite ? Project::query()->findOrFail($validated['source_project_id']) : null;

        return [
            'project_id' => $project->id,
            'source_type' => $validated['source_type'],
            'source_project_id' => $sourceProject?->id,
            'dispatch_date' => $validated['dispatch_date'],
            'expected_delivery_date' => $validated['expected_delivery_date'] ?? null,
            'dispatch_from' => $sourceProject?->project_name ?? $validated['dispatch_from'],
            'dispatch_from_address' => $validated['dispatch_from_address'] ?? $sourceProject?->location,
            'project_name' => $project->project_name,
            'delivery_address' => $validated['delivery_address'] ?? $project->location,
            'transport_mode' => $validated['transport_mode'] ?? null,
            'vehicle_number' => $validated['vehicle_number'] ?? null,
            'driver_name' => $validated['driver_name'] ?? null,
            'driver_mobile' => $validated['driver_mobile'] ?? null,
            'transporter_name' => $validated['transporter_name'] ?? null,
            'challan_number' => $validated['challan_number'] ?? null,
            'reference_number' => $validated['reference_number'] ?? null,
            'dispatch_notes' => $validated['dispatch_notes'] ?? null,
            'internal_remarks' => $validated['internal_remarks'] ?? null,
        ];
    }

    private function saveItems(MaterialDispatch $dispatch, array $items): void
    {
        foreach (array_values($items) as $index => $item) {
            $product = MaterialType::query()->findOrFail($item['material_type_id']);
            $unit = UnitMaster::query()->findOrFail($item['unit_master_id']);
            $brand = ! empty($item['brand_master_id']) ? BrandMaster::query()->find($item['brand_master_id']) : null;

            $dispatchItem = $dispatch->items()->create([
                'material_type_id' => $product->id,
                'material_variant_id' => $item['material_variant_id'] ?? null,
                'material_specification_id' => $item['material_specification_id'] ?? null,
                'material_grade_id' => $item['material_grade_id'] ?? null,
                'brand_master_id' => $brand?->id,
                'unit_master_id' => $unit->id,

                'product_name' => $this->productDisplayName($product),
                'product_code' => $this->productCode($product),
                'specification_text' => $item['specification_text'] ?? null,
                'brand_name' => $brand?->brand_name,
                'unit_name' => $this->unitDisplayName($unit),
                'unit_code' => $this->unitCode($unit),

                'dispatched_quantity' => $item['dispatched_quantity'],
                'sort_order' => $index + 1,
                'remarks' => $item['remarks'] ?? null,
            ]);

            if (! empty($item['material_requirement_item_id'])) {
                $dispatchItem->allocations()->create([
                    'material_requirement_item_id' => $item['material_requirement_item_id'],
                    'allocated_quantity' => $item['dispatched_quantity'],
                    'received_quantity' => 0,
                ]);
            }
        }
    }

    /**
     * Display dispatch.
     */
    public function show(MaterialDispatch $materialDispatch): View
    {
        $materialDispatch->load([
            'project',
            'createdBy',
            'dispatchedBy',
            'cancelledBy',
            'sourceProject',
            'items.materialType',
            'items.materialVariant',
            'items.brand',
            'items.unit',
            'items.allocations.materialRequirementItem',
            'receipts',
        ]);

        return view('material-dispatches.show', compact('materialDispatch'));
    }

    /**
     * Show edit form.
     */
    public function edit(MaterialDispatch $materialDispatch): View
    {
        abort_unless(
            $materialDispatch->status === MaterialDispatch::STATUS_DRAFT,
            403,
            'Only Draft dispatches can be edited.'
        );

        return view('material-dispatches.edit', $this->formData($materialDispatch));
    }

    /**
     * Update dispatch.
     */
    public function update(
        Request $request,
        MaterialDispatch $materialDispatch
    ): RedirectResponse {
        abort_unless(
            $materialDispatch->status === MaterialDispatch::STATUS_DRAFT,
            403,
            'Only Draft dispatches can be edited.'
        );

        $validated = $this->validateDispatch($request, $materialDispatch);

        DB::transaction(function () use ($validated, $materialDispatch): void {
            $materialDispatch->update($this->headerValues($validated));
            $materialDispatch->items()->delete();
            $this->saveItems($materialDispatch, $validated['items']);
        });

        return redirect()
            ->route('material-dispatches.show', $materialDispatch)
            ->with('success', 'Dispatch updated successfully.');
    }

    /**
     * Delete a draft dispatch.
     */
    public function destroy(
        MaterialDispatch $materialDispatch
    ): RedirectResponse {
        abort_unless(
            $materialDispatch->status === MaterialDispatch::STATUS_DRAFT,
            403,
            'Only Draft dispatches can be deleted.'
        );

        $materialDispatch->delete();

        return redirect()
            ->route('material-dispatches.index')
            ->with('success', 'Dispatch deleted successfully.');
    }

    /**
     * Mark draft dispatch as sent.
     */
    public function dispatch(
        MaterialDispatch $materialDispatch
    ): RedirectResponse {
        abort_unless(
            $materialDispatch->status === MaterialDispatch::STATUS_DRAFT,
            403,
            'Only Draft dispatches can be dispatched.'
        );

        if (!$materialDispatch->items()->exists()) {
            return back()->withErrors([
                'dispatch' => 'At least one material item is required before dispatch.',
            ]);
        }

        $requirementItemIds = $materialDispatch->items()->with('allocations')->get()
            ->flatMap->allocations->pluck('material_requirement_item_id');

        if ($cancelled = MaterialRequirementCancellation::cancelledAmong($requirementItemIds)) {
            return back()->withErrors([
                'dispatch' => "{$cancelled} was cancelled. Edit this dispatch and remove its materials, or delete the dispatch.",
            ]);
        }

        // From here on the material is out of the sending site's stock, so check it once more.
        DB::transaction(function () use ($materialDispatch): void {
            if ($materialDispatch->source_project_id) {
                Project::query()->whereKey($materialDispatch->source_project_id)->lockForUpdate()->first();
                $this->validateSiteStock($materialDispatch->source_project_id, $materialDispatch->items->toArray());
            }

            $materialDispatch->update([
                'status' => MaterialDispatch::STATUS_DISPATCHED,
                'dispatched_by' => Auth::id(),
                'dispatched_at' => now(),
            ]);
        });

        return redirect()
            ->route('material-dispatches.show', $materialDispatch)
            ->with('success', 'Materials marked as dispatched.');
    }

    /**
     * Undo a dispatch that was sent by mistake: back to Draft, as long as the site received nothing.
     */
    public function recall(MaterialDispatch $materialDispatch): RedirectResponse
    {
        $problem = DB::transaction(function () use ($materialDispatch): ?string {
            $dispatch = MaterialDispatch::query()->lockForUpdate()->findOrFail($materialDispatch->id);

            if ($dispatch->status !== MaterialDispatch::STATUS_DISPATCHED) {
                return 'Only a dispatch that nothing was received from can be taken back.';
            }

            if ($receipt = $dispatch->receipts()->first()) {
                return "The site already entered receipt {$receipt->receipt_number} for this dispatch.";
            }

            $dispatch->update([
                'status' => MaterialDispatch::STATUS_DRAFT,
                'dispatched_by' => null,
                'dispatched_at' => null,
            ]);

            return null;
        });

        return $problem
            ? back()->withErrors(['dispatch' => $problem])
            : back()->with('success', 'Dispatch is a Draft again. Correct it or delete it.');
    }

    /**
     * Requirement items of a site that nothing is on its way for yet.
     */
    public function approvedRequirementItems(Request $request): JsonResponse
    {
        $requirements = MaterialRequirement::query()
            ->where('project_id', $request->integer('project_id'))
            ->where('status', 'Approved')
            ->with(['items.materialType', 'items.materialVariant', 'items.grade', 'items.specification', 'items.brand', 'items.unit'])
            ->orderBy('required_date')
            ->orderBy('id')
            ->get();

        $supply = $this->supply->forItems(
            $requirements->flatMap->items,
            $request->integer('except_dispatch_id') ?: null
        );

        return response()->json([
            'requirements' => $requirements->map(fn (MaterialRequirement $requirement): array => [
                'id' => $requirement->id,
                'display_number' => $this->requirementNumber($requirement->id),
                'required_date' => $requirement->required_date?->format('d M Y'),
                'priority' => $requirement->priority,
                'items' => $requirement->items
                    ->filter(fn (MaterialRequirementItem $item): bool => $supply[$item->id]['needed'] > 0)
                    ->map(fn (MaterialRequirementItem $item): array => $this->describeItem($item) + [
                        'material_requirement_item_id' => $item->id,
                        'source_label' => $this->requirementNumber($requirement->id),
                        'needed' => $supply[$item->id]['needed'],
                    ])->values(),
            ])->filter(fn (array $requirement): bool => $requirement['items']->isNotEmpty())->values(),
        ]);
    }

    /**
     * Material that a site has in stock and can send to another site.
     */
    public function siteStock(Project $project): JsonResponse
    {
        return response()->json([
            'stock' => $this->inventory->projectInventory($project->id, true)->map(fn (array $row): array => [
                'material_type_id' => $row['material_type_id'],
                'product_name' => $row['material_type_name'],
                'material_variant_id' => $row['material_variant_id'],
                'variant_name' => $row['variant_name'],
                'material_specification_id' => $row['material_specification_id'],
                'specification_name' => $row['specification_name'],
                'specification_text' => $row['specification_name'],
                'material_grade_id' => $row['material_grade_id'],
                'grade_name' => $row['grade_name'],
                'brand_master_id' => $row['brand_master_id'],
                'brand_name' => $row['brand_name'],
                'unit_master_id' => $row['unit_master_id'],
                'unit_name' => $row['unit_name'],
                'available' => $row['available_qty'],
            ])->values(),
        ]);
    }

    private function requirementNumber(int $id): string
    {
        return 'MR-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    /** A material with the names that the form shows. */
    private function describeItem(MaterialRequirementItem|MaterialDispatchItem $item): array
    {
        return [
            'material_type_id' => $item->material_type_id,
            'product_name' => $item->materialType ? $this->productDisplayName($item->materialType) : 'Product',
            'material_variant_id' => $item->material_variant_id,
            'variant_name' => $item->materialVariant?->variant_name,
            'material_specification_id' => $item->material_specification_id,
            'specification_name' => $item->specification?->specification_name,
            'specification_text' => $item->specification_text,
            'material_grade_id' => $item->material_grade_id,
            'grade_name' => $item->grade?->grade_name,
            'brand_master_id' => $item->brand_master_id,
            'brand_name' => $item->brand?->brand_name,
            'unit_master_id' => $item->unit_master_id,
            'unit_name' => $item->unit ? ($this->unitCode($item->unit) ?: $this->unitDisplayName($item->unit)) : null,
            'remarks' => $item->remarks,
        ];
    }

    /**
     * Form lookup data.
     */
    private function formData(?MaterialDispatch $dispatch = null): array
    {
        $oldItems = old('items');
        $items = is_array($oldItems)
            ? collect($oldItems)->filter(fn ($item): bool => is_array($item) && ! empty($item['material_type_id']))
            : ($dispatch?->items()->with('allocations')->get() ?? collect())->map(fn (MaterialDispatchItem $item): array => $item->toArray() + [
                'material_requirement_item_id' => $item->allocations->first()?->material_requirement_item_id,
            ]);

        return [
            'materialDispatch' => $dispatch,
            'projects' => Project::query()->selectable()->orderBy('project_name')
                ->get(['id', 'project_code', 'project_name', 'location']),
            'units' => UnitMaster::query()->where('is_active', true)->orderBy('unit_name')->get(),
            'formItems' => $items->map(function (array $item): array {
                $model = (new MaterialDispatchItem)->forceFill(
                    collect($item)->only([
                        'material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id',
                        'brand_master_id', 'unit_master_id', 'specification_text', 'remarks',
                    ])->map(fn ($value) => $value === '' ? null : $value)->all()
                );
                $requirementItem = MaterialRequirementItem::query()->find($item['material_requirement_item_id'] ?? null);

                return $this->describeItem($model) + [
                    'dispatched_quantity' => $item['dispatched_quantity'] ?? null,
                    'material_requirement_item_id' => $requirementItem?->id,
                    'source_label' => $requirementItem ? $this->requirementNumber($requirementItem->material_requirement_id) : null,
                ];
            })->values()->all(),
            'recentItems' => [],
            'canAddProducts' => collect(['material_dispatches.create', 'material_dispatches.edit', 'materials.manage', 'material_types.approve'])
                ->contains(fn (string $permission): bool => auth()->user()->hasPermission($permission)),
        ];
    }

    /**
     * Validate header and item rows.
     */
    private function validateDispatch(Request $request, ?MaterialDispatch $dispatch = null): array
    {
        $validated = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'source_type' => ['required', 'in:HEAD_OFFICE,WAREHOUSE,SITE'],
            'source_project_id' => ['nullable', 'required_if:source_type,SITE', 'integer', 'exists:projects,id', 'different:project_id'],
            'dispatch_date' => ['required', 'date'],
            'expected_delivery_date' => ['nullable', 'date'],
            'dispatch_from' => ['nullable', 'required_unless:source_type,SITE', 'string', 'max:255'],
            'dispatch_from_address' => ['nullable', 'string', 'max:500'],
            'delivery_address' => ['nullable', 'string'],
            'transport_mode' => ['nullable', 'string', 'max:100'],
            'vehicle_number' => ['nullable', 'string', 'max:100'],
            'driver_name' => ['nullable', 'string', 'max:150'],
            'driver_mobile' => ['nullable', 'string', 'max:30'],
            'transporter_name' => ['nullable', 'string', 'max:255'],
            'challan_number' => ['nullable', 'string', 'max:100'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'dispatch_notes' => ['nullable', 'string'],
            'internal_remarks' => ['nullable', 'string'],

            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.material_requirement_item_id' => ['nullable', 'integer', 'exists:material_requirement_items,id'],
            'items.*.material_type_id' => ['required', 'integer', 'exists:material_types,id'],
            'items.*.material_variant_id' => ['nullable', 'integer', 'exists:material_variants,id'],
            'items.*.material_specification_id' => ['nullable', 'integer', 'exists:material_specifications,id'],
            'items.*.material_grade_id' => ['nullable', 'integer', 'exists:material_grades,id'],
            'items.*.brand_master_id' => ['nullable', 'integer', 'exists:brand_masters,id'],
            'items.*.unit_master_id' => ['required', 'integer', 'exists:unit_masters,id'],
            'items.*.specification_text' => ['nullable', 'string', 'max:500'],
            'items.*.dispatched_quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'items.*.remarks' => ['nullable', 'string', 'max:1000'],
        ], [
            'source_project_id.required_if' => 'Select the site it is sent from.',
            'source_project_id.different' => 'The sending site and the receiving site must be different.',
            'dispatch_from.required_unless' => 'Enter where it is sent from.',
            'items.required' => 'Add at least one material.',
        ]);

        $validated['items'] = array_values($validated['items']);
        $this->validateItemRelationships($validated, $dispatch?->id);

        if ($validated['source_type'] === MaterialDispatch::SOURCE_SITE) {
            $this->validateSiteStock((int) $validated['source_project_id'], $validated['items']);
        }

        return $validated;
    }

    /** A site can only send what it has. */
    private function validateSiteStock(int $projectId, array $items): void
    {
        $this->inventory->validateAvailableStock($projectId, $items, ['dispatched_quantity']);
    }

    /**
     * Requirement links: same site, same product and unit, and not more than is still needed.
     */
    private function validateItemRelationships(array $validated, ?int $currentDispatchId = null): void
    {
        $requirementItems = MaterialRequirementItem::query()
            ->with('materialRequirement')
            ->whereIn('id', collect($validated['items'])->pluck('material_requirement_item_id')->filter())
            ->get()
            ->keyBy('id');
        $supply = $this->supply->forItems($requirementItems, $currentDispatchId);
        $used = [];
        $errors = [];

        foreach ($validated['items'] as $index => $item) {
            $row = $index + 1;
            $variantId = $item['material_variant_id'] ?? null;

            if ($variantId && ! MaterialVariant::query()->whereKey($variantId)->where('material_type_id', $item['material_type_id'])->exists()) {
                $errors["items.{$index}.material_variant_id"][] = "Row {$row}: this size does not belong to the product.";
            }

            if (empty($item['material_requirement_item_id'])) {
                continue;
            }

            $requirementItem = $requirementItems->get((int) $item['material_requirement_item_id']);
            $requirement = $requirementItem->materialRequirement;

            if ($requirement?->status !== 'Approved' || (int) $requirement->project_id !== (int) $validated['project_id']) {
                $errors["items.{$index}.material_requirement_item_id"][] = "Row {$row}: only approved requirements of the receiving site can be supplied.";

                continue;
            }

            if ((int) $requirementItem->material_type_id !== (int) $item['material_type_id']
                || (int) $requirementItem->unit_master_id !== (int) $item['unit_master_id']) {
                $errors["items.{$index}.material_type_id"][] = "Row {$row}: the product and unit must match the requirement.";

                continue;
            }

            $used[$requirementItem->id] = round(($used[$requirementItem->id] ?? 0) + (float) $item['dispatched_quantity'], 3);

            if ($used[$requirementItem->id] - $supply[$requirementItem->id]['needed'] > 0.0005) {
                $errors["items.{$index}.dispatched_quantity"][] =
                    "Row {$row}: only ".formatQuantity($supply[$requirementItem->id]['needed']).' is still needed for '.$this->requirementNumber($requirement->id).'.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Generate next dispatch number.
     */
    private function nextDispatchNumber(): string
    {
        $year = now()->format('Y');

        $prefix = "MD-{$year}-";

        $last = MaterialDispatch::acrossProjects()
            ->where('dispatch_number', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('dispatch_number');

        $next = 1;

        if ($last) {
            $parts = explode('-', $last);

            $sequence = (int) end($parts);

            $next = $sequence + 1;
        }

        return $prefix . str_pad(
            (string) $next,
            4,
            '0',
            STR_PAD_LEFT
        );
    }

    /**
     * Product display-name compatibility helper.
     */
    private function productDisplayName(MaterialType $product): string
    {
        return (string) (
            $product->name
            ?? $product->material_type_name
            ?? $product->product_name
            ?? 'Product'
        );
    }

    /**
     * Product code compatibility helper.
     */
    private function productCode(MaterialType $product): ?string
    {
        return $product->catalogue_source_code
            ?? $product->code
            ?? $product->material_type_code
            ?? null;
    }

    /**
     * Unit display-name compatibility helper.
     */
    private function unitDisplayName(UnitMaster $unit): string
    {
        return (string) (
            $unit->unit_name
            ?? $unit->name
            ?? $unit->unit
            ?? ''
        );
    }

    /**
     * Unit-code compatibility helper.
     */
    private function unitCode(UnitMaster $unit): ?string
    {
        return $unit->unit_code
            ?? $unit->code
            ?? $unit->short_name
            ?? null;
    }
}