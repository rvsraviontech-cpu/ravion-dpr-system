<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A labourer who did a Work Done activity. Entries made before labour was chosen
 * by name have no labourer, only a labour group (or designation) and a count.
 */
class WorkDoneItemLabour extends Model
{
    protected $fillable = [
        'work_done_item_id',
        'labour_id',
        'designation_role_id',
        'labour_group_id',
        'contractor_id',
        'quantity',
        'remarks',
        'sort_order',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'sort_order' => 'integer',
    ];

    public function workDoneItem(): BelongsTo
    {
        return $this->belongsTo(
            WorkDoneItem::class,
            'work_done_item_id'
        );
    }

    public function labour(): BelongsTo
    {
        return $this->belongsTo(Labour::class)->withTrashed();
    }

    public function labourGroup(): BelongsTo
    {
        return $this->belongsTo(LabourGroup::class);
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function designationRole(): BelongsTo
    {
        return $this->belongsTo(
            DesignationRole::class,
            'designation_role_id'
        );
    }

    /** What the labourer does, such as Mason. */
    public function getWorkTypeAttribute(): ?string
    {
        return $this->labour?->designationRole?->name
            ?? $this->labourGroup?->name
            ?? $this->designationRole?->name;
    }

    /** "Ravi Kumar (Mason)", or "Mason × 4" for an entry that has only a count. */
    public function getLabelAttribute(): string
    {
        if ($this->labour) {
            return $this->labour->full_name.($this->work_type ? " ({$this->work_type})" : '');
        }

        return ($this->work_type ?? 'Labour')." × {$this->quantity}";
    }
}
