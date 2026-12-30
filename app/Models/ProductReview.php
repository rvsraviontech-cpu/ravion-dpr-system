<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing an engineer added to the Product Master, waiting for Admin or PMO.
 */
class ProductReview extends Model
{
    public const TYPE_LABELS = [
        'product' => 'Product',
        'variant' => 'Sub item / size',
        'grade' => 'Grade',
        'brand' => 'Brand',
        'specification' => 'Specification',
    ];

    protected $fillable = [
        'material_type_id',
        'entry_type',
        'entry_id',
        'entry_name',
        'is_new',
        'project_id',
        'status',
        'requested_by',
        'reviewed_by',
        'reviewed_at',
        'outcome',
    ];

    protected $casts = [
        'entry_id' => 'integer',
        'is_new' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(MaterialType::class, 'material_type_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'Pending');
    }

    public function isPending(): bool
    {
        return $this->status === 'Pending';
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->entry_type] ?? $this->entry_type;
    }
}
