<?php

namespace App\Models;

use App\Models\Concerns\LimitedToOwnProjects;
use App\Support\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaterialDispatch extends Model
{
    use LimitedToOwnProjects;

    public const STATUS_DRAFT = 'Draft';
    public const STATUS_DISPATCHED = 'Dispatched';
    public const STATUS_PARTIALLY_RECEIVED = 'Partially Received';
    public const STATUS_RECEIVED = 'Received';
    public const STATUS_CLOSED = 'Closed';
    public const STATUS_CANCELLED = 'Cancelled';

    public const SOURCE_HEAD_OFFICE = 'HEAD_OFFICE';
    public const SOURCE_WAREHOUSE = 'WAREHOUSE';
    public const SOURCE_SITE = 'SITE';

    /** Statuses in which the material has left the place it was sent from. */
    public const SENT_STATUSES = [
        self::STATUS_DISPATCHED,
        self::STATUS_PARTIALLY_RECEIVED,
        self::STATUS_RECEIVED,
        self::STATUS_CLOSED,
    ];

    /** Statuses in which the site can still receive it. */
    public const RECEIVABLE_STATUSES = [
        self::STATUS_DISPATCHED,
        self::STATUS_PARTIALLY_RECEIVED,
    ];

    protected $fillable = [
        'dispatch_number',
        'project_id',
        'source_type',
        'source_project_id',
        'dispatch_date',
        'expected_delivery_date',

        'dispatch_from',
        'dispatch_from_address',

        'project_name',
        'delivery_address',

        'transport_mode',
        'vehicle_number',
        'driver_name',
        'driver_mobile',
        'transporter_name',
        'challan_number',
        'reference_number',

        'status',

        'dispatch_notes',
        'internal_remarks',

        'created_by',
        'dispatched_by',
        'dispatched_at',

        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'dispatch_date' => 'date',
        'expected_delivery_date' => 'date',
        'dispatched_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Dispatches that took material out of a site's stock, for the sites the user may see. */
    public static function sentFromSites(?int $projectId = null): Builder
    {
        return static::acrossProjects()
            ->whereNotNull('source_project_id')
            ->whereIn('status', self::SENT_STATUSES)
            ->when($projectId, fn (Builder $query) => $query->where('source_project_id', $projectId))
            ->when(
                ProjectAccess::isLimitedToAssignedProjects(),
                fn (Builder $query) => $query->whereIn('source_project_id', ProjectAccess::assignedProjectIdsQuery())
            );
    }

    /** The site it was sent from, when it came from another site. */
    public function sourceProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'source_project_id');
    }

    public function getSourceLabelAttribute(): string
    {
        return match ($this->source_type) {
            self::SOURCE_WAREHOUSE => 'Warehouse',
            self::SOURCE_SITE => 'Another site',
            default => 'Head Office',
        };
    }

    public function items(): HasMany
    {
        return $this->hasMany(MaterialDispatchItem::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function dispatchedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function getTotalDispatchedQuantityAttribute(): float
    {
        return (float) $this->items->sum('dispatched_quantity');
    }

    public function getTotalAcceptedQuantityAttribute(): float
    {
        return (float) $this->items->sum('accepted_quantity');
    }

    public function getTotalShortQuantityAttribute(): float
    {
        return (float) $this->items->sum('short_quantity');
    }

    public function getTotalDamagedQuantityAttribute(): float
    {
        return (float) $this->items->sum('damaged_quantity');
    }

    public function getTotalRejectedQuantityAttribute(): float
    {
        return (float) $this->items->sum('rejected_quantity');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isDispatched(): bool
    {
        return $this->status === self::STATUS_DISPATCHED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }
    public function receipts(): HasMany
    {
        return $this->hasMany(MaterialReceived::class, 'material_dispatch_id');
    }
}