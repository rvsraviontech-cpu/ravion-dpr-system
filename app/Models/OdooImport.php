<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One Excel sheet from Odoo that was added. */
class OdooImport extends Model
{
    use KeepsEveryChange;

    protected $fillable = ['file_name', 'path', 'sheet', 'rows', 'added', 'updated', 'repeated', 'sorted_before', 'created_by'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
