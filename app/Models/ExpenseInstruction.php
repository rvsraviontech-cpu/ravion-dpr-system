<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the CEO tells Accounts about a month's expenses, on one kind of expense or on all of them. */
class ExpenseInstruction extends Model
{
    use KeepsEveryChange;

    protected $fillable = ['month', 'topic', 'text', 'created_by', 'noted_by', 'noted_at', 'withdrawn_at'];

    protected $casts = ['month' => 'date', 'noted_at' => 'datetime', 'withdrawn_at' => 'datetime'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function noter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'noted_by');
    }

    public function scopeToNote(Builder $query): void
    {
        $query->whereNull('withdrawn_at')->whereNull('noted_at');
    }
}
