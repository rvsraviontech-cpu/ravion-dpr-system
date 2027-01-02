<?php

namespace App\Models;

use App\Models\Concerns\HasEntryClockTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaterialReceived extends Model
{
    use HasEntryClockTime;

    public const SOURCE_DIRECT = 'DIRECT';
    public const SOURCE_PURCHASE_ORDER = 'PO';
    public const SOURCE_REQUIREMENT = 'MR';
    public const SOURCE_DISPATCH = 'DISPATCH';

    protected $fillable = [
        'dpr_id',
        'receipt_number',
        'receipt_source',
        'purchase_order_id',
        'material_dispatch_id',
        'material_dispatch_receipt_id',
        'material_requirement_id',
        'source_reference',
        'project_id',
        'user_id',

        'project_block_id',
        'project_floor_id',
        'project_unit_id',
        'storage_location',

        // Legacy single-material fields
        'material_category_id',
        'material_id',
        'material_category',
        'material_name',
        'specification',
        'brand',
        'quantity_received',
        'unit',

        'vendor_id',
        'vendor_name',

        'supplied_by_contractor',
        'contractor_id',

        'vehicle_number',
        'driver_name',
        'challan_number',
        'bill_number',

        'received_date',
        'received_time',
        'material_condition',

        'accepted_quantity',
        'short_quantity',
        'damaged_quantity',
        'rejected_quantity',

        'site_engineer_verification_status',
        'pmo_verification_status',
        'accountant_verification_status',

        'status',
        'remarks',

        'submitted_at',
        'approved_at',
        'approved_by',
        'return_reason',
        'returned_by',
        'returned_at',

        'accountant_verified_by',
        'accountant_verified_at',

        'subtotal',
        'tax_amount',
        'other_charges',
        'grand_total',
        'bill_date',
        'account_bill_id',
    ];

    use Concerns\LimitedToOwnProjects;

    protected $casts = [
        'received_date' => 'date',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'returned_at' => 'datetime',
        'accountant_verified_at' => 'datetime',

        'supplied_by_contractor' => 'boolean',

        'quantity_received' => 'decimal:3',
        'accepted_quantity' => 'decimal:3',
        'short_quantity' => 'decimal:3',
        'damaged_quantity' => 'decimal:3',
        'rejected_quantity' => 'decimal:3',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'other_charges' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'bill_date' => 'date',
    ];

    /*
    |--------------------------------------------------------------------------
    | Header Relationships
    |--------------------------------------------------------------------------
    */

    public function dpr(): BelongsTo
    {
        return $this->belongsTo(
            Dpr::class,
            'dpr_id'
        );
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function materialDispatch(): BelongsTo
    {
        return $this->belongsTo(MaterialDispatch::class, 'material_dispatch_id');
    }

    public function materialDispatchReceipt(): BelongsTo
    {
        return $this->belongsTo(MaterialDispatchReceipt::class, 'material_dispatch_receipt_id');
    }

    public function materialRequirement(): BelongsTo
    {
        return $this->belongsTo(MaterialRequirement::class, 'material_requirement_id');
    }

    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'user_id'
        );
    }

    public function creator(): BelongsTo
    {
        return $this->engineer();
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(
            ProjectBlock::class,
            'project_block_id'
        );
    }

    public function projectBlock(): BelongsTo
    {
        return $this->block();
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(
            ProjectFloor::class,
            'project_floor_id'
        );
    }

    public function projectFloor(): BelongsTo
    {
        return $this->floor();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(
            ProjectUnit::class,
            'project_unit_id'
        );
    }

    /** Read this one: on old receipts the column "unit" holds the material's unit, such as Bags, and hides unit(). */
    public function projectUnit(): BelongsTo
    {
        return $this->belongsTo(ProjectUnit::class, 'project_unit_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(
            Vendor::class,
            'vendor_id'
        );
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(
            Contractor::class,
            'contractor_id'
        );
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'approved_by'
        );
    }

    public function accountantVerifier(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'accountant_verified_by'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Material Items
    |--------------------------------------------------------------------------
    */

    public function items(): HasMany
    {
        return $this->hasMany(
            MaterialReceivedItem::class,
            'material_received_id'
        )
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /*
    |--------------------------------------------------------------------------
    | Material Receipt Photos
    |--------------------------------------------------------------------------
    */

    /** Auto, hamali and other charges: on the vendor's bill, or paid separately. */
    public function charges(): HasMany
    {
        return $this->hasMany(MaterialReceivedCharge::class)->orderBy('id');
    }

    /** Delivered by a vendor in the last two months, not billed yet, and no photo of the bill. */
    public function scopeBillPhotoMissing(Builder $query): void
    {
        $query->whereIn('status', ['Submitted', 'Approved'])
            ->whereNull('grand_total')
            ->where(fn (Builder $pending) => $pending->whereNull('accountant_verification_status')->orWhere('accountant_verification_status', '!=', 'Bill Verified'))
            ->where(fn (Builder $source) => $source->whereNull('receipt_source')->orWhere('receipt_source', '!=', self::SOURCE_DISPATCH))
            ->where('received_date', '>=', today()->subDays(60))
            ->whereDoesntHave('photos', fn (Builder $photo) => $photo->where('photo_type', 'Bill / Invoice'));
    }

    /** What this delivery's bill became in Accounts. */
    public function accountBill(): BelongsTo
    {
        return $this->belongsTo(AccountBill::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(
            MaterialReceivedPhoto::class,
            'material_received_id'
        )
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function receiptLevelPhotos(): HasMany
    {
        return $this->hasMany(
            MaterialReceivedPhoto::class,
            'material_received_id'
        )
            ->whereNull('material_received_item_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /*
    |--------------------------------------------------------------------------
    | Legacy Relationships
    |--------------------------------------------------------------------------
    */

    public function materialCategory(): BelongsTo
    {
        return $this->belongsTo(
            MaterialCategory::class,
            'material_category_id'
        );
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(
            Material::class,
            'material_id'
        );
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(
            MaterialVerification::class,
            'material_received_id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Quantity Helpers
    |--------------------------------------------------------------------------
    */

    public function getTotalQuantityReceivedAttribute(): float
    {
        if (
            $this->relationLoaded('items')
            && $this->items->isNotEmpty()
        ) {
            return (float) $this->items->sum(
                'quantity_received'
            );
        }

        if ($this->items()->exists()) {
            return (float) $this->items()->sum(
                'quantity_received'
            );
        }

        return (float) ($this->quantity_received ?? 0);
    }

    public function getTotalAcceptedQuantityAttribute(): float
    {
        if (
            $this->relationLoaded('items')
            && $this->items->isNotEmpty()
        ) {
            return (float) $this->items->sum(
                'accepted_quantity'
            );
        }

        if ($this->items()->exists()) {
            return (float) $this->items()->sum(
                'accepted_quantity'
            );
        }

        return (float) ($this->accepted_quantity ?? 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Record Helpers
    |--------------------------------------------------------------------------
    */

    public function getHasItemRowsAttribute(): bool
    {
        if ($this->relationLoaded('items')) {
            return $this->items->isNotEmpty();
        }

        return $this->items()->exists();
    }

    /** More came than the purchase order asked for, so PMO should look before approving. */
    public function getHasExtraAttribute(): bool
    {
        return $this->items->contains(fn (MaterialReceivedItem $item): bool => (float) $item->excess_quantity > 0);
    }

    public function getHasMultipleItemsAttribute(): bool
    {
        if ($this->relationLoaded('items')) {
            return $this->items->count() > 1;
        }

        return $this->items()->count() > 1;
    }

    public function getHasPhotosAttribute(): bool
    {
        if ($this->relationLoaded('photos')) {
            return $this->photos->isNotEmpty();
        }

        return $this->photos()->exists();
    }

    public function getPhotoCountAttribute(): int
    {
        if ($this->relationLoaded('photos')) {
            return $this->photos->count();
        }

        return $this->photos()->count();
    }

    /** How the material reached the site, in words. */
    /** GRN, so that it is not mistaken for a Material Requirement (MR) number. */
    public static function nextNumber(): string
    {
        $year = now()->format('Y');
        // Goods Receipt Note. "MR" is what everyone calls a Material Requirement.
        $prefix = "GRN-{$year}-";

        $last = MaterialReceived::acrossProjects()
            ->where('receipt_number', 'like', $prefix . '%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('receipt_number');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function getSourceLabelAttribute(): string
    {
        return match ($this->receipt_source) {
            self::SOURCE_PURCHASE_ORDER => 'Purchase Order',
            self::SOURCE_REQUIREMENT => 'Material Requirement',
            self::SOURCE_DISPATCH => $this->materialDispatch?->source_label ?? 'Dispatch',
            default => 'Direct',
        };
    }

    /** Number of the order, requirement or dispatch it was received against. */
    public function getSourceNumberAttribute(): ?string
    {
        return $this->source_reference
            ?? $this->purchaseOrder?->po_number
            ?? $this->materialDispatch?->dispatch_number;
    }

    public function getReceivedTimeAttribute(?string $value): ?string
    {
        return $this->entryClockTime($value);
    }
}
