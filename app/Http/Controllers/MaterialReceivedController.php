<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\AccountBill;
use App\Models\MaterialDispatch;
use App\Models\MaterialReceived;
use App\Models\MaterialReceivedCharge;
use App\Models\MaterialReceivedItem;
use App\Models\MaterialRequirement;
use App\Models\MaterialReceivedPhoto;
use App\Models\Project;
use App\Models\ProjectBlock;
use App\Models\ProjectFloor;
use App\Models\ProjectUnit;
use App\Models\PurchaseOrder;
use App\Models\UnitMaster;
use App\Models\Vendor;
use App\Services\AccountsService;
use App\Services\MaterialReceiptService;
use App\Services\ReceiptBillService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use App\Support\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class MaterialReceivedController extends Controller
{
    /**
     * Supported photo classifications.
     */
    private const PHOTO_TYPES = [
        'Material Photo',
        'Delivery Vehicle',
        'Unloading',
        'Challan',
        'Bill / Invoice',
        'Material Condition',
        'Storage Location',
        'Test Certificate',
        'Other',
    ];

    /** Request field and column that names the record behind each kind of receipt. */
    private const SOURCE_FIELDS = [
        MaterialReceived::SOURCE_PURCHASE_ORDER => 'purchase_order_id',
        MaterialReceived::SOURCE_REQUIREMENT => 'material_requirement_id',
        MaterialReceived::SOURCE_DISPATCH => 'material_dispatch_id',
    ];

    public function __construct(private MaterialReceiptService $receipts) {}

    /**
     * Display Material Receipt headers.
     */
    public function index(Request $request): View
    {
        $user = auth()->user();
        $roleName = $user->role?->name;
        $isAccountant = $roleName === 'Accountant';

        $accountantStatusFilter = $request->input('accountant_status');

        $useDefaultAccountantQueue = $isAccountant
            && ! $request->has('status')
            && ! $request->has('accountant_status');

        $query = MaterialReceived::query()
            ->with([
                'project',
                'engineer',
                'block',
                'floor',
                'projectUnit',
                'vendor',
                'contractor',
                'approver',
                'accountantVerifier',
                'materialDispatch',
                'purchaseOrder',

                'items.pendingClassification.unit',
                'items.materialType.unit',
                    'items.materialVariant',
                'items.brand',
                'items.specification',
                'items.grade',
                'items.unit',
            'items.purchaseOrderItem',
            'items.materialVariant',
            'items.purchaseOrderItemAllocation',

                'photos.materialReceivedItem.materialType',
                'photos.uploader',

                // Legacy relationships.
                'materialCategory',
                'material',
            ]);

        if ($request->filled('project_id')) {
            $query->where(
                'project_id',
                $request->integer('project_id')
            );
        }

        if ($useDefaultAccountantQueue) {
            $query
                ->where('status', 'Approved')
                ->where(function (Builder $builder) {
                    $builder
                        ->whereNull('accountant_verification_status')
                        ->orWhere(
                            'accountant_verification_status',
                            'Pending'
                        );
                });
        } else {
            if ($request->filled('status')) {
                $query->where(
                    'status',
                    $request->string('status')->toString()
                );
            }

            if (
                $request->filled('accountant_status')
                && $accountantStatusFilter !== 'all'
            ) {
                if ($accountantStatusFilter === 'Amount missing') {
                    $query->where('accountant_verification_status', 'Bill Verified')
                        ->whereNull('grand_total')
                        ->has('items')
                        ->where(fn (Builder $builder) => $builder->whereNull('receipt_source')
                            ->orWhere('receipt_source', '!=', MaterialReceived::SOURCE_DISPATCH));
                } elseif ($accountantStatusFilter === 'Pending') {
                    $query->where(function (Builder $builder) {
                        $builder
                            ->whereNull('accountant_verification_status')
                            ->orWhere(
                                'accountant_verification_status',
                                'Pending'
                            );
                    });
                } else {
                    $query->where(
                        'accountant_verification_status',
                        $accountantStatusFilter
                    );
                }
            }
        }

        // Deliveries whose bill the accountant is still waiting for.
        if ($request->input('bill_photo') === 'missing') {
            $query->billPhotoMissing()->when(ProjectAccess::isLimitedToAssignedProjects(), fn (Builder $own) => $own->where('user_id', auth()->id()));
        }

        if ($request->filled('received_date')) {
            $query->whereDate(
                'received_date',
                $request->input('received_date')
            );
        }

        if ($request->filled('search')) {
            $search = trim(
                $request->string('search')->toString()
            );

            $query->where(function (Builder $builder) use ($search) {
                $builder
                    ->where('challan_number', 'like', "%{$search}%")
                    ->orWhere('receipt_number', 'like', "%{$search}%")
                    ->orWhere('source_reference', 'like', "%{$search}%")
                    ->orWhere('bill_number', 'like', "%{$search}%")
                    ->orWhere('vehicle_number', 'like', "%{$search}%")
                    ->orWhere('vendor_name', 'like', "%{$search}%")
                    ->orWhereHas(
                        'project',
                        fn (Builder $projectQuery) =>
                            $projectQuery
                                ->where(
                                    'project_name',
                                    'like',
                                    "%{$search}%"
                                )
                                ->orWhere(
                                    'project_code',
                                    'like',
                                    "%{$search}%"
                                )
                    )
->orWhereHas(
                        'items.pendingClassification',
                        fn (Builder $pendingQuery) =>
                            $pendingQuery
                                ->where(
                                    'raw_material_name',
                                    'like',
                                    "%{$search}%"
                                )
                                ->orWhere(
                                    'raw_brand',
                                    'like',
                                    "%{$search}%"
                                )
                                ->orWhere(
                                    'raw_specification',
                                    'like',
                                    "%{$search}%"
                                )
                                ->orWhere(
                                    'raw_grade',
                                    'like',
                                    "%{$search}%"
                                )
                    )
                    ->orWhereHas(
                        'items.materialType',
                        fn (Builder $typeQuery) =>
                            $typeQuery->where(
                                'material_type_name',
                                'like',
                                "%{$search}%"
                            )
                    )
                    ->orWhereHas(
                        'items.brand',
                        fn (Builder $brandQuery) =>
                            $brandQuery->where(
                                'brand_name',
                                'like',
                                "%{$search}%"
                            )
                    );
            });
        }

        $materialReceiveds = $query
            ->orderByDesc('received_date')
            ->orderByDesc('id')
            ->paginate(7)
            ->withQueryString();

        $projects = $this->availableProjects();

        $todayReceipts = MaterialReceived::query()
            ->with('items')
            ->whereDate('received_date', today())
            ->get();

        $totalReceivedToday = $todayReceipts->sum(
            fn (MaterialReceived $receipt) =>
                $receipt->total_quantity_received
        );

        $draftCount = MaterialReceived::query()
            ->where('status', 'Draft')
            ->count();

        $submittedCount = MaterialReceived::query()
            ->where('status', 'Submitted')
            ->count();

        $approvedCount = MaterialReceived::query()
            ->where('status', 'Approved')
            ->count();

        $pendingAccountantCount = MaterialReceived::query()
            ->where('status', 'Approved')
            ->where(function (Builder $builder) {
                $builder
                    ->whereNull('accountant_verification_status')
                    ->orWhere(
                        'accountant_verification_status',
                        'Pending'
                    );
            })
            ->count();

        $billVerifiedTodayCount = MaterialReceived::query()
            ->where(
                'accountant_verification_status',
                'Bill Verified'
            )
            ->whereDate('accountant_verified_at', today())
            ->count();

        $effectiveStatusFilter = $useDefaultAccountantQueue
            ? 'Approved'
            : $request->input('status');

        $effectiveAccountantStatusFilter =
            $useDefaultAccountantQueue
                ? 'Pending'
                : ($accountantStatusFilter ?? 'all');

        return view(
            'material-received.index',
            compact(
                'materialReceiveds',
                'projects',
                'totalReceivedToday',
                'draftCount',
                'submittedCount',
                'approvedCount',
                'pendingAccountantCount',
                'billVerifiedTodayCount',
                'isAccountant',
                'effectiveStatusFilter',
                'effectiveAccountantStatusFilter'
            )
        );
    }

    /**
     * Choose what arrived, or show the form for the chosen order, requirement or dispatch.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $source = null;

        foreach (self::SOURCE_FIELDS as $type => $field) {
            // After a validation error or a restored phone draft, the address may not name the source.
            $id = $request->integer($field) ?: (old('receipt_source') === $type ? (int) old($field) : 0);

            if (! $id) {
                continue;
            }

            $source = $this->receipts->findSource($type, $id);
            abort_unless($source, 404);

            if (! $this->receipts->isOpen($source)) {
                return redirect()->route('material-received.create', ['project_id' => $source->project_id])
                    ->with('error', $this->sourceNumber($source)." is {$source->status}, so nothing more can be received against it.");
            }

            return view('material-received.form', $this->formData($type, $source));
        }

        if ($request->boolean('direct') || old('receipt_source') === MaterialReceived::SOURCE_DIRECT) {
            return view('material-received.form', $this->formData(MaterialReceived::SOURCE_DIRECT) + [
                'chosenProjectId' => $request->integer('project_id') ?: null,
            ]);
        }

        $projects = $this->availableProjects();
        $project = $projects->firstWhere('id', $request->integer('project_id'))
            ?? ($projects->count() === 1 ? $projects->first() : null);

        return view('material-received.choose', [
            'projects' => $projects,
            'project' => $project,
            'expected' => $project ? $this->expectedAt($project) : null,
        ]);
    }

    /**
     * Store a receipt with its material rows and photos.
     */
    public function store(Request $request): RedirectResponse
    {
        return $this->saveReceipt($request, null);
    }

    /**
     * Display a receipt.
     */
    public function show(
        Request $request,
        MaterialReceived $materialReceived
    ): View {
        $materialReceived->load(
            $this->receiptRelationships()
        );

        // The same challan twice usually means that one delivery was entered twice.
        $sameChallan = $materialReceived->challan_number
            ? MaterialReceived::query()
                ->whereKeyNot($materialReceived->id)
                ->where('project_id', $materialReceived->project_id)
                ->where('challan_number', $materialReceived->challan_number)
                ->where('status', '!=', 'Rejected')
                // Two vendors can use the same challan number.
                ->when($materialReceived->vendor_id, fn (Builder $query, int $vendorId) => $query
                    ->where(fn (Builder $vendor) => $vendor->whereNull('vendor_id')->orWhere('vendor_id', $vendorId)))
                ->latest('id')
                ->first()
            : null;

        $bills = app(ReceiptBillService::class);
        $user = $request->user();
        $showBill = $materialReceived->status === 'Approved' && $bills->hasBill($materialReceived)
            && (in_array($user->role?->name, ['Admin', 'CEO'], true)
                || $user->hasPermission('material_received.accountant_verify')
                || $user->hasPermission('material_received.approve'));
        $billRows = $showBill ? $bills->rows($materialReceived) : [];
        $billCharges = $showBill ? $bills->chargeRows($materialReceived) : [];

        // A delivery can arrive without the vendor's name. The bill has it.
        $billVendors = $showBill && ! $materialReceived->vendor_id ? Vendor::query()->where('is_active', true)->orderBy('vendor_name')->pluck('vendor_name', 'id') : collect();

        return view('material-received.show', compact('materialReceived', 'sameChallan', 'showBill', 'billRows', 'billCharges', 'billVendors'));
    }

    /**
     * Show the edit form.
     */
    public function edit(MaterialReceived $materialReceived): View
    {
        $this->abortUnlessDraft($materialReceived);

        $type = $this->receiptSource($materialReceived);
        $source = $this->receipts->findSource($type, $materialReceived->{self::SOURCE_FIELDS[$type] ?? 'id'});

        // The order or dispatch behind it can be gone; what was entered stays editable.
        return view('material-received.form', $this->formData($source ? $type : MaterialReceived::SOURCE_DIRECT, $source, $materialReceived));
    }

    /**
     * Update a draft: its details, material rows and photos.
     */
    public function update(Request $request, MaterialReceived $materialReceived): RedirectResponse
    {
        $this->abortUnlessDraft($materialReceived);

        return $this->saveReceipt($request, $materialReceived);
    }

    private function saveReceipt(Request $request, ?MaterialReceived $receipt): RedirectResponse
    {
        $validated = $this->validateReceipt($request);
        $type = $validated['receipt_source'];
        $source = $this->receipts->findSource($type, (int) ($validated[self::SOURCE_FIELDS[$type] ?? ''] ?? 0));

        if ($type !== MaterialReceived::SOURCE_DIRECT && ! $source) {
            throw ValidationException::withMessages(['receipt_source' => 'Choose what this material was received against.']);
        }

        if ($source && ! $this->receipts->isOpen($source)) {
            throw ValidationException::withMessages([
                'receipt_source' => $this->sourceNumber($source)." is {$source->status}, so nothing more can be received against it.",
            ]);
        }

        $projectId = (int) ($source ? $source->project_id : ($validated['project_id'] ?? 0));
        $this->validateSite($projectId, $validated, $receipt);

        $storedPaths = [];
        $pathsToDelete = [];

        try {
            $saved = DB::transaction(function () use ($request, $validated, $type, $source, $projectId, $receipt, &$storedPaths, &$pathsToDelete): MaterialReceived {
                if ($receipt) {
                    // Someone may have submitted it on another phone since this form was opened.
                    $receipt = MaterialReceived::query()->lockForUpdate()->findOrFail($receipt->id);
                    $this->abortUnlessDraft($receipt);
                }

                $oldValues = $receipt ? $this->auditValues($receipt) : null;
                $prepared = $this->receipts->prepareRows($type, $source, $validated['items'], $receipt);
                $attributes = $this->receiptAttributes($validated, $type, $source, $projectId);

                if ($receipt) {
                    $receipt->update($attributes);
                    $pathsToDelete = $this->removePhotos($receipt, $validated['remove_photo_ids'] ?? []);
                } else {
                    $receipt = MaterialReceived::create($attributes + [
                        'receipt_number' => MaterialReceived::nextNumber(),
                        'user_id' => auth()->id(),
                        'received_time' => now()->format('H:i:s'),
                        'material_condition' => 'Pending Verification',
                        'site_engineer_verification_status' => 'Pending',
                        'pmo_verification_status' => 'Pending',
                        'accountant_verification_status' => 'Pending',
                        'status' => 'Draft',
                    ]);
                }

                $items = $this->receipts->saveItems($receipt, $prepared);

                $this->storeUploadedPhotos(
                    request: $request,
                    materialReceived: $receipt,
                    createdItemsByIndex: $items,
                    storedPaths: $storedPaths
                );

                $receipt->unsetRelations()->load($this->receiptRelationships());

                AuditHelper::log(
                    'Material Received',
                    $oldValues ? 'Updated' : 'Created',
                    'MaterialReceived',
                    $receipt->id,
                    'Material receipt '.($oldValues ? 'updated' : 'created').' with '
                        .$receipt->items->count().' material item(s) and '.$receipt->photos->count().' photo(s).',
                    $oldValues,
                    $this->auditValues($receipt)
                );

                return $receipt;
            });
        } catch (ValidationException|HttpExceptionInterface $exception) {
            $this->deleteStoredPaths($storedPaths);

            throw $exception;
        } catch (Throwable $exception) {
            $this->deleteStoredPaths($storedPaths);
            report($exception);

            return back()->withInput()->with('error', 'Unable to save the material receipt. Please try again.');
        }

        $this->deleteStoredPaths($pathsToDelete);

        $redirect = redirect()->route('material-received.show', $saved);

        if (! $request->boolean('submit_now') || ! $request->user()->hasPermission('material_received.create')) {
            return $redirect->with('success', 'Material receipt saved as Draft. Submit it when it is complete.');
        }

        $problem = $this->submitReceipt($saved);

        return $problem
            ? $redirect->with('error', "Saved as Draft, but not submitted. {$problem}")
            : $redirect->with('success', 'Material receipt submitted for approval.');
    }

    private function receiptAttributes(array $validated, string $type, mixed $source, int $projectId): array
    {
        // Vendor of the order; a dispatch comes from our own store or site.
        $vendorId = match ($type) {
            MaterialReceived::SOURCE_PURCHASE_ORDER => $source->vendor_id,
            MaterialReceived::SOURCE_DISPATCH => null,
            default => $validated['vendor_id'] ?? null,
        };

        return [
            'project_id' => $projectId,
            'receipt_source' => $type,
            'purchase_order_id' => $type === MaterialReceived::SOURCE_PURCHASE_ORDER ? $source->id : null,
            'material_requirement_id' => $type === MaterialReceived::SOURCE_REQUIREMENT ? $source->id : null,
            'material_dispatch_id' => $type === MaterialReceived::SOURCE_DISPATCH ? $source->id : null,
            'source_reference' => $source ? $this->sourceNumber($source) : null,
            'project_block_id' => $validated['project_block_id'] ?? null,
            'project_floor_id' => $validated['project_floor_id'] ?? null,
            'project_unit_id' => $validated['project_unit_id'] ?? null,
            'storage_location' => $this->nullableTrim($validated['storage_location'] ?? null),
            'vendor_id' => $vendorId,
            'vendor_name' => $vendorId ? Vendor::query()->whereKey($vendorId)->value('vendor_name') : null,
            'vehicle_number' => $this->nullableTrim($validated['vehicle_number'] ?? null),
            'driver_name' => $this->nullableTrim($validated['driver_name'] ?? null),
            'challan_number' => $this->nullableTrim($validated['challan_number'] ?? null),
            'bill_number' => $this->nullableTrim($validated['bill_number'] ?? null),
            'received_date' => $validated['received_date'],
            'remarks' => $this->nullableTrim($validated['remarks'] ?? null),
        ];
    }

    /** @return array<int, string> files to delete once everything is saved */
    private function removePhotos(MaterialReceived $receipt, array $ids): array
    {
        return $receipt->photos()->whereIn('id', $ids)->get()
            ->map(function (MaterialReceivedPhoto $photo): string {
                $photo->delete();

                return $photo->file_path;
            })
            ->all();
    }

    private function abortUnlessDraft(MaterialReceived $receipt): void
    {
        abort_if($receipt->status !== 'Draft', 403, 'Only Draft material receipts can be edited.');
    }

    /**
     * Submit a Draft receipt for approval.
     */
    public function submit(MaterialReceived $materialReceived): RedirectResponse
    {
        $problem = $this->submitReceipt($materialReceived);

        return $problem
            ? back()->with('error', $problem)
            : back()->with('success', 'Material receipt submitted for approval.');
    }

    /** Returns what went wrong, or null when it was submitted. */
    private function submitReceipt(MaterialReceived $materialReceived): ?string
    {
        try {
            DB::transaction(function () use ($materialReceived): void {
                $receipt = MaterialReceived::query()->lockForUpdate()->findOrFail($materialReceived->id);

                if ($receipt->status !== 'Draft') {
                    throw ValidationException::withMessages(['status' => 'Only Draft material receipts can be submitted.']);
                }

                if (! $receipt->items()->exists() && empty($receipt->material_id)) {
                    throw ValidationException::withMessages(['items' => 'Add at least one material before submission.']);
                }

                $columns = ['status', 'site_engineer_verification_status', 'submitted_at'];
                $oldValues = $receipt->only($columns);

                $this->receipts->post($receipt);

                $receipt->update([
                    'status' => 'Submitted',
                    'site_engineer_verification_status' => 'Verified',
                    'submitted_at' => now(),
                    'return_reason' => null,
                    'returned_by' => null,
                    'returned_at' => null,
                ]);

                AuditHelper::log(
                    'Material Received',
                    'Submitted',
                    'MaterialReceived',
                    $receipt->id,
                    'Material receipt submitted for approval.',
                    $oldValues,
                    $receipt->only($columns)
                );
            });
        } catch (ValidationException $exception) {
            return collect($exception->errors())->flatten()->first();
        } catch (Throwable $exception) {
            report($exception);

            return 'Unable to submit the material receipt. No quantities were changed.';
        }

        return null;
    }

    /**
     * Send a Submitted receipt back to the site for correction.
     */
    public function sendBack(Request $request, MaterialReceived $materialReceived): RedirectResponse
    {
        $reason = trim($request->validate([
            'return_reason' => ['required', 'string', 'max:1000'],
        ], ['return_reason.required' => 'Write what needs to be corrected.'])['return_reason']);

        try {
            DB::transaction(function () use ($materialReceived, $reason): void {
                $receipt = MaterialReceived::query()->lockForUpdate()->findOrFail($materialReceived->id);

                if ($receipt->status !== 'Submitted') {
                    throw ValidationException::withMessages(['status' => 'Only Submitted material receipts can be sent back.']);
                }

                $this->receipts->unpost($receipt);

                $receipt->update([
                    'status' => 'Draft',
                    'site_engineer_verification_status' => 'Pending',
                    'pmo_verification_status' => 'Pending',
                    'submitted_at' => null,
                    'return_reason' => $reason,
                    'returned_by' => auth()->id(),
                    'returned_at' => now(),
                ]);

                AuditHelper::log(
                    'Material Received',
                    'Returned',
                    'MaterialReceived',
                    $receipt->id,
                    'Material receipt sent back for correction: '.$reason,
                    ['status' => 'Submitted'],
                    ['status' => 'Draft', 'return_reason' => $reason]
                );
            });
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first());
        }

        return back()->with('success', 'Sent back to the site for correction.');
    }

    /**
     * Approve a Submitted receipt.
     */
    public function approve(
        MaterialReceived $materialReceived
    ): RedirectResponse {
        // Read again under a lock: it may have been sent back a moment ago.
        return DB::transaction(fn (): RedirectResponse => $this->approveReceipt(
            MaterialReceived::query()->lockForUpdate()->findOrFail($materialReceived->id)
        ));
    }

    private function approveReceipt(MaterialReceived $materialReceived): RedirectResponse
    {
        if ($materialReceived->status !== 'Submitted') {
            return back()->with(
                'error',
                'Only Submitted material receipts can be approved.'
            );
        }

        $oldValues = [
            'status' =>
                $materialReceived->status,

            'pmo_verification_status' =>
                $materialReceived->pmo_verification_status,

            'approved_by' =>
                $materialReceived->approved_by,

            'approved_at' =>
                $materialReceived->approved_at,
        ];

        $materialReceived->update([
            'status' => 'Approved',

            'pmo_verification_status' =>
                'Approved',

            'approved_by' => auth()->id(),

            'approved_at' => now(),
        ]);

        $materialReceived->refresh();

        AuditHelper::log(
            'Material Received',
            'Approved',
            'MaterialReceived',
            $materialReceived->id,
            'Material receipt approved.',
            $oldValues,
            [
                'status' =>
                    $materialReceived->status,

                'pmo_verification_status' =>
                    $materialReceived->pmo_verification_status,

                'approved_by' =>
                    $materialReceived->approved_by,

                'approved_at' =>
                    $materialReceived->approved_at,
            ]
        );

        return back()->with(
            'success',
            'Material receipt approved successfully.'
        );
    }

    /**
     * Verify the supplier bill by Accounts: the amount of every item, and the bill's photo.
     * Saving it again corrects the amounts. Material without a vendor bill is only marked.
     */
    public function accountantVerify(
        Request $request,
        ReceiptBillService $bills,
        MaterialReceived $materialReceived
    ): RedirectResponse {
        if ($materialReceived->status !== 'Approved') {
            return back()->with('error', 'The material receipt must be approved by PMO before accountant verification.');
        }

        $hasBill = $bills->hasBill($materialReceived);
        $verified = $materialReceived->accountant_verification_status === 'Bill Verified';

        if ($verified && ! $hasBill) {
            return back()->with('error', 'This supplier bill has already been verified by Accounts.');
        }

        $data = $hasBill ? $this->validateBill($request, $bills, $materialReceived) : [];
        $values = fn (): array => $materialReceived->only([
            'accountant_verification_status', 'accountant_verified_by', 'accountant_verified_at',
            'bill_number', 'bill_date', 'subtotal', 'tax_amount', 'other_charges', 'grand_total',
        ]) + ['items' => $materialReceived->items->map->only(['id', 'rate', 'discount_amount', 'tax_percent', 'tax_amount', 'line_amount'])->all(),
            'charges' => $materialReceived->charges()->get()->map->only(['name', 'paid_separately', 'amount', 'tax_percent', 'tax_amount', 'paid_to', 'paid_by'])->all()];
        $oldValues = $values();
        $storedPaths = [];

        try {
            DB::transaction(function () use ($request, $bills, $materialReceived, $data, $hasBill, $verified, $values, $oldValues, &$storedPaths): void {
                if ($hasBill) {
                    $bills->save($materialReceived, $data);
                    $this->keepPayment($request, $materialReceived->accountBill()->first(), $data);

                    if ($files = $request->file('bill_photos')) {
                        $this->storeBillPhotos($files, $materialReceived, $storedPaths);
                    }
                }

                $materialReceived->update([
                    'accountant_verification_status' => 'Bill Verified',
                    'accountant_verified_by' => auth()->id(),
                    'accountant_verified_at' => now(),
                ]);

                AuditHelper::log(
                    'Material Received',
                    $verified ? 'Bill Amounts Changed' : 'Accountant Verified',
                    'MaterialReceived',
                    $materialReceived->id,
                    $verified ? 'Supplier bill amounts changed by Accounts.' : 'Supplier bill verified by Accounts.',
                    $oldValues,
                    $values()
                );
            });
        } catch (Throwable $exception) {
            $this->deleteStoredPaths($storedPaths);

            throw $exception;
        }

        // Paid already: the payment with its reference and proof comes next.
        $bill = $hasBill && in_array($request->input('payment'), ['paid', 'partly'], true) && auth()->user()->hasPermission('accounts.manage') ? $materialReceived->fresh()->accountBill : null;
        if ($bill && $bill->balance > 0 && ($bill->canBePaid() || $bill->to_release > 0)) {
            return redirect()->route('accounts.payments.create', ['bill' => $bill->id, 'paid' => 1] + ($request->input('payment') === 'partly' ? ['amount' => $data['part_amount']] : []))->with('success', 'The bill is saved. Now enter how it was paid.');
        }

        return redirect()->route('material-received.show', $materialReceived)
            ->with('success', $verified ? 'Bill amounts saved.' : 'Supplier bill verified successfully by Accounts.');
    }

    /** The bill often reaches the site after the delivery, so its photo can be added later. */
    public function addBillPhotos(Request $request, MaterialReceived $materialReceived): RedirectResponse
    {
        abort_if(in_array($materialReceived->status, ['Draft', 'Rejected'], true), 422, 'Add the photo on the edit page while the receipt is a draft.');

        $request->validate(
            ['bill_photos' => ['required', 'array', 'max:10'], 'bill_photos.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240']],
            ['bill_photos.required' => 'Choose the photo or PDF of the bill.', 'bill_photos.*.mimes' => 'The bill must be a photo or a PDF.', 'bill_photos.*.max' => 'Each bill photo or PDF may be up to 10 MB.']
        );
        $storedPaths = [];

        try {
            DB::transaction(function () use ($request, $materialReceived, &$storedPaths): void {
                $this->storeBillPhotos($request->file('bill_photos'), $materialReceived, $storedPaths);
                AuditHelper::log('Material Received', 'Bill Photo Added', 'MaterialReceived', $materialReceived->id, 'Bill photo added after the delivery.');
            });
        } catch (Throwable $exception) {
            $this->deleteStoredPaths($storedPaths);

            throw $exception;
        }

        return back()->with('success', 'Bill photo added. Accounts can see it now.');
    }

    private function storeBillPhotos(array $files, MaterialReceived $receipt, array &$storedPaths): void
    {
        $photos = Request::create('/', 'POST',
            ['photos' => array_fill(0, count($files), ['photo_type' => 'Bill / Invoice'])], [],
            ['photos' => array_map(fn ($file): array => ['file' => $file], array_values($files))]);
        $this->storeUploadedPhotos($photos, $receipt, [], $storedPaths);
    }

    /** What the accountant says about paying the bill: the latest date, and a part that is paid already. */
    private function keepPayment(Request $request, AccountBill $bill, array $data): void
    {
        if (! auth()->user()->hasPermission('accounts.manage')) {
            return;
        }
        if (($data['payment'] ?? null) === 'partly' && (float) $data['part_amount'] >= $bill->balance) {
            throw ValidationException::withMessages(['part_amount' => rupees($bill->balance).' is left to pay on this bill. Choose Paid if all of it is paid, or write a lower amount.']);
        }
        if ($request->has('pay_by')) {
            app(AccountsService::class)->payBy($bill, $data['pay_by'] ?? null);
        }
    }

    private function validateBill(Request $request, ReceiptBillService $bills, MaterialReceived $receipt): array
    {
        $data = $request->validate([
            'vendor_id' => ['nullable', Rule::requiredIf(! $receipt->vendor_id && ! $receipt->vendor_name), 'exists:vendors,id'],
            'bill_number' => ['required', 'string', 'max:100'],
            'bill_date' => ['nullable', 'date', 'before_or_equal:today'],
            'bill_total' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'charges' => ['nullable', 'array', 'max:30'],
            'charges.*.name' => ['nullable', 'required_with:charges.*.amount', 'string', 'max:100'],
            'charges.*.amount' => ['nullable', 'numeric', 'between:-9999999999,9999999999'],
            'charges.*.tax' => ['nullable', 'numeric', 'between:0,100'],
            'separate' => ['nullable', 'array', 'max:30'],
            'separate.*.id' => ['nullable', 'integer', 'distinct'],
            'separate.*.name' => ['nullable', 'required_with:separate.*.amount', 'string', 'max:100'],
            'separate.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'separate.*.paid_to' => ['nullable', 'string', 'max:255'],
            'separate.*.paid_by' => ['nullable', Rule::in(MaterialReceivedCharge::PAYERS)],
            'items' => ['required', 'array'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'items.*.tax' => ['nullable', 'numeric', 'between:0,100'],
            'bill_photos' => ['nullable', 'array', 'max:10'],
            'bill_photos.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'payment' => ['nullable', Rule::in(['unpaid', 'partly', 'paid'])],
            'part_amount' => ['nullable', 'required_if:payment,partly', 'numeric', 'gt:0', 'max:9999999999'],
            'pay_by' => ['nullable', 'date', 'after_or_equal:'.($request->date('bill_date') ?? $receipt->bill_date ?? $receipt->received_date ?? today())->format('Y-m-d')],
        ], [
            'part_amount.required_if' => 'Write how much of the bill is paid.',
            'part_amount.gt' => 'Write how much of the bill is paid.',
            'pay_by.after_or_equal' => 'The "Pay by" date cannot be before the bill date.',
            'vendor_id.required' => 'Choose the vendor printed on the bill.',
            'charges.*.name.required_with' => 'Enter the name of every charge that has an amount.',
            'separate.*.name.required_with' => 'Enter the name of every charge that has an amount.',
            'items.*.amount.required' => 'Enter the amount of every item.',
            'bill_photos.*.mimes' => 'The bill must be a photo or a PDF.',
            'bill_photos.*.max' => 'Each bill photo or PDF may be up to 10 MB.',
        ]);

        $like = clone $receipt;
        $like->vendor_id ??= $data['vendor_id'] ?? null;
        $other = $request->boolean('same_bill') ? null : $bills->sameBill($like, trim($data['bill_number']));

        if ($other) {
            throw ValidationException::withMessages(['same_bill' => "Bill {$data['bill_number']} from this vendor is already entered on "
                .($other->receipt_number ?: '#'.$other->id).'. Check that it is not entered twice.']);
        }

        return $data;
    }

    /**
     * Delete a single photo from a Draft receipt.
     *
     * A dedicated route can point here later if we want AJAX/image-card
     * deletion. Edit form removal also works through remove_photo_ids[].
     */
    public function destroyPhoto(
        MaterialReceived $materialReceived,
        MaterialReceivedPhoto $photo
    ): RedirectResponse {
        if ($materialReceived->status !== 'Draft') {
            abort(
                403,
                'Photos can only be removed while the receipt is Draft.'
            );
        }

        if (
            (int) $photo->material_received_id
            !== (int) $materialReceived->id
        ) {
            abort(404);
        }

        $oldValues = [
            'photo_id' => $photo->id,
            'photo_type' => $photo->photo_type,
            'file_path' => $photo->file_path,
            'caption' => $photo->caption,
        ];

        $filePath = $photo->file_path;
        $photoId = $photo->id;

        DB::transaction(function () use (
            $photo,
            $materialReceived,
            $oldValues,
            $photoId
        ): void {
            $photo->delete();

            AuditHelper::log(
                'Material Received',
                'Photo Deleted',
                'MaterialReceived',
                $materialReceived->id,
                'Material receipt photo deleted.',
                $oldValues,
                [
                    'photo_id' => $photoId,
                    'deleted' => true,
                ]
            );
        });

        $this->deleteStoredPaths([$filePath]);

        return back()->with(
            'success',
            'Photo removed successfully.'
        );
    }

    /**
     * Delete a Draft receipt only.
     */
    public function destroy(
        MaterialReceived $materialReceived
    ): RedirectResponse {
        if ($materialReceived->status !== 'Draft') {
            return back()->with(
                'error',
                'Only Draft material receipts can be deleted.'
            );
        }

        $materialReceived->load(
            $this->receiptRelationships()
        );

        $oldValues = $this->auditValues(
            $materialReceived
        );

        $photoPaths = $materialReceived->photos
            ->pluck('file_path')
            ->filter()
            ->values()
            ->all();

        DB::transaction(
            function () use (
                $materialReceived,
                $oldValues
            ): void {
                $receiptId = $materialReceived->id;

                $materialReceived->delete();

                AuditHelper::log(
                    'Material Received',
                    'Deleted',
                    'MaterialReceived',
                    $receiptId,
                    'Draft material receipt deleted.',
                    $oldValues,
                    null
                );
            }
        );

        $this->deleteStoredPaths($photoPaths);

        return redirect()
            ->route('material-received.index')
            ->with(
                'success',
                'Draft material receipt deleted successfully.'
            );
    }

    /**
     * Check the shape of what was entered. MaterialReceiptService checks the material rows themselves.
     */
    private function validateReceipt(Request $request): array
    {
        $quantity = ['nullable', 'numeric', 'gte:0', 'max:99999999'];

        return $request->validate([
            'receipt_source' => ['required', 'string', 'in:DIRECT,PO,MR,DISPATCH'],
            'purchase_order_id' => ['nullable', 'integer'],
            'material_requirement_id' => ['nullable', 'integer'],
            'material_dispatch_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'required_if:receipt_source,DIRECT', 'integer'],
            'project_block_id' => ['nullable', 'integer'],
            'project_floor_id' => ['nullable', 'integer'],
            'project_unit_id' => ['nullable', 'integer'],
            'storage_location' => ['nullable', 'string', 'max:255'],
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'],
            'vehicle_number' => ['nullable', 'string', 'max:100'],
            'driver_name' => ['nullable', 'string', 'max:255'],
            'challan_number' => ['nullable', 'string', 'max:255'],
            'bill_number' => ['nullable', 'string', 'max:255'],
            'received_date' => ['required', 'date', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:3000'],

            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.source_line_id' => ['nullable', 'integer'],
            'items.*.material_type_id' => ['nullable', 'integer'],
            'items.*.material_variant_id' => ['nullable', 'integer'],
            'items.*.material_specification_id' => ['nullable', 'integer'],
            'items.*.material_grade_id' => ['nullable', 'integer'],
            'items.*.brand_master_id' => ['nullable', 'integer'],
            'items.*.unit_master_id' => ['nullable', 'integer', 'exists:unit_masters,id'],
            'items.*.quantity_received' => $quantity,
            'items.*.short_quantity' => $quantity,
            'items.*.damaged_quantity' => $quantity,
            'items.*.rejected_quantity' => $quantity,
            'items.*.remarks' => ['nullable', 'string', 'max:1000'],

            'photos' => ['nullable', 'array', 'max:30'],
            'photos.*.file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'photos.*.photo_type' => ['nullable', 'string', 'in:'.implode(',', self::PHOTO_TYPES)],
            'photos.*.caption' => ['nullable', 'string', 'max:500'],
            'photos.*.item_index' => ['nullable', 'integer', 'min:0'],
            'remove_photo_ids' => ['nullable', 'array'],
            'remove_photo_ids.*' => ['integer'],
        ], [
            'project_id.required_if' => 'Select the project.',
            'received_date.before_or_equal' => 'The received date cannot be in the future.',
            'items.required' => 'Add at least one material.',
            'photos.max' => 'A maximum of 30 photos can be added at one time.',
            'photos.*.file.image' => 'Every photo must be an image.',
            'photos.*.file.mimes' => 'Photos must be JPG, PNG or WEBP images.',
            'photos.*.file.max' => 'Each photo may be up to 10 MB.',
        ]);
    }

    private function validateSite(int $projectId, array $validated, ?MaterialReceived $receipt): void
    {
        if (! $this->availableProjects()->contains('id', $projectId) && $receipt?->project_id !== $projectId) {
            throw ValidationException::withMessages(['project_id' => 'Select an active project assigned to your account.']);
        }

        foreach ([
            'project_block_id' => ProjectBlock::class,
            'project_floor_id' => ProjectFloor::class,
            'project_unit_id' => ProjectUnit::class,
        ] as $field => $model) {
            if (! empty($validated[$field]) && ! $model::query()->whereKey($validated[$field])->where('project_id', $projectId)->exists()) {
                throw ValidationException::withMessages([$field => 'The selected block, floor or unit does not belong to this project.']);
            }
        }
    }

    /** Everything on its way to a project or still needed there. */
    private function expectedAt(Project $project): array
    {
        $drafts = MaterialReceived::query()
            ->where('project_id', $project->id)
            ->where('status', 'Draft')
            ->latest('id')
            ->get(['id', 'receipt_number', 'purchase_order_id', 'material_requirement_id', 'material_dispatch_id']);

        $card = fn ($source, string $type): array => [
            'source' => $source,
            'number' => $this->sourceNumber($source),
            'lines' => $this->receipts->expectedLines($source)->values(),
            'draft' => $drafts->firstWhere(self::SOURCE_FIELDS[$type], $source->id),
            'url' => route('material-received.create', [self::SOURCE_FIELDS[$type] => $source->id]),
        ];
        $withLines = fn (array $card): bool => $card['lines']->isNotEmpty();

        return [
            'dispatches' => MaterialDispatch::query()
                ->where('project_id', $project->id)
                ->whereIn('status', MaterialDispatch::RECEIVABLE_STATUSES)
                ->with('sourceProject')
                ->orderBy('dispatch_date')->orderBy('id')->get()
                ->map(fn (MaterialDispatch $dispatch): array => $card($dispatch, MaterialReceived::SOURCE_DISPATCH))
                ->filter($withLines)->values(),

            'orders' => PurchaseOrder::query()
                ->where('project_id', $project->id)
                ->whereIn('status', [PurchaseOrder::STATUS_ISSUED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED])
                ->orderBy('po_date')->orderBy('id')->get()
                ->map(fn (PurchaseOrder $order): array => $card($order, MaterialReceived::SOURCE_PURCHASE_ORDER))
                ->filter($withLines)->values(),

            'requirements' => MaterialRequirement::query()
                ->where('project_id', $project->id)
                ->where('status', 'Approved')
                ->orderBy('required_date')->orderBy('id')->get()
                ->map(fn (MaterialRequirement $requirement): array => $card($requirement, MaterialReceived::SOURCE_REQUIREMENT))
                ->filter($withLines)->values(),
        ];
    }

    private function receiptSource(MaterialReceived $receipt): string
    {
        return isset(self::SOURCE_FIELDS[$receipt->receipt_source]) ? $receipt->receipt_source : MaterialReceived::SOURCE_DIRECT;
    }

    private function sourceNumber(PurchaseOrder|MaterialRequirement|MaterialDispatch $source): string
    {
        return match (true) {
            $source instanceof PurchaseOrder => $source->po_number,
            $source instanceof MaterialDispatch => $source->dispatch_number,
            $source instanceof MaterialRequirement => 'MR-'.str_pad((string) $source->id, 4, '0', STR_PAD_LEFT),
        };
    }

    /**
     * Data of the entry form, for a new receipt and for a draft.
     */
    private function formData(string $type, mixed $source = null, ?MaterialReceived $receipt = null): array
    {
        $receipt?->load($this->receiptRelationships());
        $user = auth()->user();
        $data = [
            'receipt' => $receipt,
            'type' => $type,
            'source' => $source,
            'sourceNumber' => $source ? $this->sourceNumber($source) : null,
            'projects' => $this->availableProjects(),
            'vendors' => Vendor::query()->where('is_active', true)->orderBy('vendor_name')->get(['id', 'vendor_name']),
            'projectBlocks' => ProjectBlock::query()->where('is_active', true)->orderBy('name')->get(),
            'projectFloors' => ProjectFloor::query()->where('is_active', true)->orderBy('sequence')->orderBy('name')->get(),
            'projectUnits' => ProjectUnit::query()->where('is_active', true)->orderBy('name')->get(),
            'photoTypes' => self::PHOTO_TYPES,
        ];

        if ($source) {
            $lineColumn = [
                MaterialReceived::SOURCE_PURCHASE_ORDER => 'purchase_order_item_allocation_id',
                MaterialReceived::SOURCE_REQUIREMENT => 'material_requirement_item_id',
                MaterialReceived::SOURCE_DISPATCH => 'material_dispatch_item_id',
            ][$type];
            $entered = $receipt?->items->keyBy($lineColumn) ?? collect();
            $lines = $this->receipts->expectedLines($source, $entered->keys()->map(fn ($id) => (int) $id)->all());

            return $data + [
                'lines' => $lines->values(),
                'entered' => $entered,
                'brands' => $type === MaterialReceived::SOURCE_REQUIREMENT ? $this->receipts->brandsFor($lines) : collect(),
            ];
        }

        $oldItems = old('items');

        return $data + [
            'units' => UnitMaster::query()->where('is_active', true)->orderBy('unit_name')->get(),
            'formItems' => is_array($oldItems)
                ? $this->describeItems(collect($oldItems)->filter(fn ($item): bool => is_array($item))
                    ->map(fn (array $item) => (new MaterialReceivedItem)->forceFill(
                        collect($item)->only([
                            'id', 'material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id',
                            'brand_master_id', 'unit_master_id', 'quantity_received', 'short_quantity', 'damaged_quantity', 'rejected_quantity', 'remarks',
                        ])->map(fn ($value) => $value === '' ? null : $value)->all()
                    )))
                : $this->describeItems($receipt?->items ?? collect()),
            'recentItems' => $this->recentItems(),
            'canAddProducts' => collect(['material_received.create', 'material_received.edit', 'materials.manage', 'material_types.approve'])
                ->contains(fn (string $permission): bool => $user->hasPermission($permission)),
        ];
    }

    /** Receipt items with the names that the entry form shows. */
    private function describeItems(iterable $items): array
    {
        $items = EloquentCollection::make($items)
            ->loadMissing(['materialType', 'materialVariant', 'specification', 'grade', 'brand', 'unit', 'pendingClassification']);

        return $items->map(fn (MaterialReceivedItem $item): array => [
            'id' => $item->id,
            'material_type_id' => $item->material_type_id,
            'product_name' => $item->materialType?->material_type_name ?? $item->pendingClassification?->raw_material_name ?? 'Material',
            'material_variant_id' => $item->material_variant_id,
            'variant_name' => $item->materialVariant?->variant_name,
            'material_specification_id' => $item->material_specification_id,
            'specification_name' => $item->specification?->specification_name,
            'material_grade_id' => $item->material_grade_id,
            'grade_name' => $item->grade?->grade_name,
            'brand_master_id' => $item->brand_master_id,
            'brand_name' => $item->brand?->brand_name,
            'quantity_received' => $item->quantity_received,
            'short_quantity' => (float) $item->short_quantity ?: null,
            'damaged_quantity' => (float) $item->damaged_quantity ?: null,
            'rejected_quantity' => (float) $item->rejected_quantity ?: null,
            'unit_master_id' => $item->unit_master_id,
            'unit_name' => $item->unit?->unit_code ?: ($item->unit?->symbol ?: $item->unit?->unit_name),
            'remarks' => $item->remarks,
            // Typed in by hand in the older form: what it is gets decided by classification.
            'fixed' => ! $item->material_type_id,
        ])->values()->all();
    }

    /** What this user received directly of late: one tap fills everything except the quantity. */
    private function recentItems(): array
    {
        $items = MaterialReceivedItem::query()
            ->whereHas('materialReceived', fn (Builder $query) => $query->where('user_id', auth()->id()))
            ->whereHas('materialType', fn (Builder $query) => $query->usable())
            ->latest('id')
            ->limit(60)
            ->get()
            ->unique(fn (MaterialReceivedItem $item): string => implode('-', [
                $item->material_type_id, $item->material_variant_id, $item->material_grade_id, $item->brand_master_id,
            ]))
            ->take(6);

        return collect($this->describeItems($items))
            ->map(fn (array $item): array => array_merge($item, array_fill_keys(
                ['id', 'quantity_received', 'short_quantity', 'damaged_quantity', 'rejected_quantity', 'remarks'], null
            )))
            ->all();
    }

    /**
     * Projects available to the current user.
     */
    private function availableProjects()
    {
        $user = auth()->user();

        if (
            in_array(
                $user->role?->name,
                ['Admin', 'PMO', 'DGM'],
                true
            )
        ) {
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

    /**
     * Receipt relationships.
     */
    private function receiptRelationships(): array
    {
        return [
            'project',
            'purchaseOrder',
            'materialDispatch.sourceProject',
            'materialRequirement',
            'returner',
            'engineer',
            'block',
            'floor',
            'projectUnit',
            'vendor',
            'contractor',
            'approver',
            'accountantVerifier',

            'items.pendingClassification.unit',
            'items.materialType.unit',
                    'items.materialVariant',
            'items.brand',
            'items.specification',
            'items.grade',
            'items.unit',
            'items.purchaseOrderItem',
            'items.materialVariant',
            'items.purchaseOrderItemAllocation',
            'items.materialRequirementItem',
            'items.photos.uploader',

            'photos.materialReceivedItem.materialType',
            'photos.uploader',

            // Legacy support.
            'materialCategory',
            'material',
        ];
    }

    /**
     * Store newly uploaded receipt photos.
     */
    private function storeUploadedPhotos(
        Request $request,
        MaterialReceived $materialReceived,
        array $createdItemsByIndex,
        array &$storedPaths
    ): void {
        $photoRows = $request->input('photos', []);
        $uploadedFiles = $request->file('photos', []);

        if (! is_array($uploadedFiles)) {
            return;
        }

        $project = $materialReceived->project
            ?? Project::find($materialReceived->project_id);

        $engineer = $materialReceived->engineer
            ?? auth()->user();

        $datePart = $materialReceived->received_date
            ? $materialReceived->received_date->format('Ymd')
            : now()->format('Ymd');

        $timePart = now()->format('His');

        $existingPhotoCount = $materialReceived
            ->photos()
            ->count();

        $sequence = $existingPhotoCount + 1;

        foreach ($uploadedFiles as $rowIndex => $fileData) {
            $uploadedFile = is_array($fileData)
                ? ($fileData['file'] ?? null)
                : null;

            if (! $uploadedFile) {
                continue;
            }

            $metadata = $photoRows[$rowIndex] ?? [];

            $photoType = $this->normalizePhotoType(
                $metadata['photo_type']
                    ?? 'Material Photo'
            );

            $caption = $this->nullableTrim(
                $metadata['caption'] ?? null
            );

            $itemIndex = isset($metadata['item_index'])
                && $metadata['item_index'] !== ''
                    ? (int) $metadata['item_index']
                    : null;

            $materialItem = $itemIndex !== null
                && isset($createdItemsByIndex[$itemIndex])
                    ? $createdItemsByIndex[$itemIndex]
                    : null;

            if ($materialItem) {
                $materialItem->loadMissing('materialType');
            }

            if ($materialItem) {
                $materialItem->loadMissing(
                    'pendingClassification'
                );
            }

            $materialName =
                $materialItem
                    ?->materialType
                    ?->material_type_name
                ?? $materialItem
                    ?->pendingClassification
                    ?->raw_material_name
                ?? 'General';

            $extension = strtolower(
                $uploadedFile->getClientOriginalExtension()
                ?: $uploadedFile->extension()
                ?: 'jpg'
            );

            $filename = $this->buildPhotoFilename(
                projectName: $project?->project_name ?? 'Project',
                materialName: $materialName,
                photoType: $photoType,
                engineerName: $engineer?->name ?? 'Engineer',
                datePart: $datePart,
                timePart: $timePart,
                sequence: $sequence,
                extension: $extension
            );

            $directory = implode('/', [
                'material-received',
                'project-' . $materialReceived->project_id,
                'receipt-' . $materialReceived->id,
            ]);

            $path = $uploadedFile->storeAs(
                $directory,
                $filename,
                'public'
            );

            $storedPaths[] = $path;

            $materialReceived->photos()->create([
                'material_received_item_id' =>
                    $materialItem?->id,

                'uploaded_by' =>
                    auth()->id(),

                'photo_type' =>
                    $photoType,

                'file_path' =>
                    $path,

                'original_name' =>
                    $uploadedFile->getClientOriginalName(),

                'mime_type' =>
                    $uploadedFile->getMimeType(),

                'file_size' =>
                    $uploadedFile->getSize(),

                'caption' =>
                    $caption,

                'sort_order' =>
                    $sequence,
            ]);

            $sequence++;
        }
    }

    /**
     * Human-readable but safe and unique file naming convention:
     *
     * ProjectName-MaterialName-PhotoType-EngineerName-
     * YYYYMMDD-HHMMSS-Sequence.ext
     */
    private function buildPhotoFilename(
        string $projectName,
        string $materialName,
        string $photoType,
        string $engineerName,
        string $datePart,
        string $timePart,
        int $sequence,
        string $extension
    ): string {
        $parts = [
            $this->filenamePart($projectName, 50),
            $this->filenamePart($materialName, 50),
            $this->filenamePart($photoType, 35),
            $this->filenamePart($engineerName, 40),
            $datePart,
            $timePart,
            str_pad(
                (string) $sequence,
                3,
                '0',
                STR_PAD_LEFT
            ),
        ];

        return implode('-', $parts)
            . '.'
            . strtolower($extension);
    }

    /**
     * Convert any human-readable field to a filesystem-safe filename part.
     */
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

    private function normalizePhotoType(
        mixed $photoType
    ): string {
        $photoType = trim((string) $photoType);

        return in_array(
            $photoType,
            self::PHOTO_TYPES,
            true
        )
            ? $photoType
            : 'Other';
    }

    /**
     * Remove files after a failed transaction or after DB deletion commits.
     */
    private function deleteStoredPaths(
        array $paths
    ): void {
        $paths = collect($paths)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($paths !== []) {
            Storage::disk('public')->delete(
                $paths
            );
        }
    }

    /**
     * Values stored in the audit trail.
     */
    private function auditValues(
        MaterialReceived $materialReceived
    ): array {
        $materialReceived->loadMissing(
            $this->receiptRelationships()
        );

        return [
            'id' =>
                $materialReceived->id,

            'dpr_id' =>
                $materialReceived->dpr_id,

            'project_id' =>
                $materialReceived->project_id,

            'receipt_source' =>
                $materialReceived->receipt_source,

            'source_reference' =>
                $materialReceived->source_reference,

            'user_id' =>
                $materialReceived->user_id,

            'project_block_id' =>
                $materialReceived->project_block_id,

            'project_floor_id' =>
                $materialReceived->project_floor_id,

            'project_unit_id' =>
                $materialReceived->project_unit_id,

            'storage_location' =>
                $materialReceived->storage_location,

            'vendor_id' =>
                $materialReceived->vendor_id,

            'vendor_name' =>
                $materialReceived->vendor_name,

            'contractor_id' =>
                $materialReceived->contractor_id,

            'vehicle_number' =>
                $materialReceived->vehicle_number,

            'driver_name' =>
                $materialReceived->driver_name,

            'challan_number' =>
                $materialReceived->challan_number,

            'bill_number' =>
                $materialReceived->bill_number,

            'received_date' =>
                $materialReceived->received_date?->format(
                    'Y-m-d'
                ),

            'status' =>
                $materialReceived->status,

            'site_engineer_verification_status' =>
                $materialReceived->site_engineer_verification_status,

            'pmo_verification_status' =>
                $materialReceived->pmo_verification_status,

            'accountant_verification_status' =>
                $materialReceived->accountant_verification_status,

            'submitted_at' =>
                $materialReceived->submitted_at,

            'approved_at' =>
                $materialReceived->approved_at,

            'approved_by' =>
                $materialReceived->approved_by,

            'accountant_verified_at' =>
                $materialReceived->accountant_verified_at,

            'accountant_verified_by' =>
                $materialReceived->accountant_verified_by,

            'remarks' =>
                $materialReceived->remarks,

            'items' => $materialReceived->items
                ->map(
                    fn ($item) => [
                        'id' =>
                            $item->id,

                        'activity_division_id' =>
                            $item->activity_division_id,

                        'activity_id' =>
                            $item->activity_id,

                        'construction_work_package_id' =>
                            $item->construction_work_package_id,

                        'work_package_code' =>
                            $item->workPackage?->code,

                        'work_package_name' =>
                            $item->workPackage?->name,

                        'pending_material_classification_id' =>
                            $item->pending_material_classification_id,

                        'pending_material_name' =>
                            $item->pendingClassification
                                ?->raw_material_name,

                        'pending_material_status' =>
                            $item->pendingClassification
                                ?->status,

                        'suggested_work_package_id' =>
                            $item->pendingClassification
                                ?->suggested_work_package_id,

                        'material_type_id' =>
                            $item->material_type_id,

                        'material_type_name' =>
                            $item->materialType
                                ?->material_type_name
                            ?? $item->pendingClassification
                                ?->raw_material_name,

                        'brand_master_id' =>
                            $item->brand_master_id,

                        'brand_name' =>
                            $item->brand?->brand_name,

                        'material_specification_id' =>
                            $item->material_specification_id,

                        'specification_name' =>
                            $item->specification
                                ?->specification_name,

                        'material_grade_id' =>
                            $item->material_grade_id,

                        'grade_name' =>
                            $item->grade?->grade_name,

                        'quantity_received' =>
                            $item->quantity_received,

                        'accepted_quantity' =>
                            $item->accepted_quantity,

                        'short_quantity' =>
                            $item->short_quantity,

                        'damaged_quantity' =>
                            $item->damaged_quantity,

                        'rejected_quantity' =>
                            $item->rejected_quantity,

                        'unit_master_id' =>
                            $item->unit_master_id,

                        'unit_name' =>
                            $item->unit?->unit_name,

                        'purpose_used_for' =>
                            $item->purpose_used_for,

                        'sort_order' =>
                            $item->sort_order,

                        'remarks' =>
                            $item->remarks,
                    ]
                )
                ->values()
                ->all(),

            'photos' => $materialReceived->photos
                ->map(
                    fn ($photo) => [
                        'id' =>
                            $photo->id,

                        'material_received_item_id' =>
                            $photo->material_received_item_id,

                        'material_name' =>
                            $photo->material_name,

                        'photo_type' =>
                            $photo->photo_type,

                        'file_path' =>
                            $photo->file_path,

                        'original_name' =>
                            $photo->original_name,

                        'mime_type' =>
                            $photo->mime_type,

                        'file_size' =>
                            $photo->file_size,

                        'caption' =>
                            $photo->caption,

                        'sort_order' =>
                            $photo->sort_order,

                        'uploaded_by' =>
                            $photo->uploaded_by,
                    ]
                )
                ->values()
                ->all(),
        ];
    }

    private function nullableTrim(
        mixed $value
    ): ?string {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === ''
            ? null
            : $trimmed;
    }
}
