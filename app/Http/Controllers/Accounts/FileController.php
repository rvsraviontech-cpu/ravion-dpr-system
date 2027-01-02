<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileController extends Controller
{
    /** Accounts staff see every file. Others see only the bills and payment proofs of their own expenses. */
    public function __invoke(Request $request, AccountFile $file): StreamedResponse
    {
        $userId = $request->user()->id;
        $own = $file->bill?->user_id === $userId
            || ($file->payment && $file->payment->lines()->whereHas('bill', fn ($bill) => $bill->where('user_id', $userId))->exists());

        abort_unless($own || $request->user()->hasPermission('accounts.view'), 403);

        return Storage::disk(AccountFile::DISK)->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
