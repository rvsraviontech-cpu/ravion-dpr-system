<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;

/** A bill photo or a payment proof. Kept off the public folder; opened only through the ERP. */
class AccountFile extends Model
{
    use KeepsEveryChange;

    public const DISK = 'local';

    public const RULES = ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'];

    protected $fillable = ['account_bill_id', 'account_payment_id', 'client_payment_receipt_id', 'path', 'original_name', 'mime_type', 'uploaded_by'];

    /** @param array<int, UploadedFile> $files */
    public static function keep(AccountBill|AccountPayment|ClientPaymentReceipt $record, array $files): void
    {
        foreach ($files as $file) {
            $record->files()->create([
                'path' => $file->store('accounts/'.now()->format('Y-m'), self::DISK),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime_type' => $file->getMimeType(),
                'uploaded_by' => auth()->id(),
            ]);
        }
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(AccountBill::class, 'account_bill_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(AccountPayment::class, 'account_payment_id');
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }
}
