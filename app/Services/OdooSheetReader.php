<?php

namespace App\Services;

use App\Models\OdooEntry;
use App\Models\OdooImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

/**
 * Reads the Excel sheets exported from Odoo's lists. Adding a sheet again changes nothing twice:
 * an entry is recognised by its journal and number, or by its contents when it has no proper number.
 */
class OdooSheetReader
{
    /** The same column has more than one name in Odoo, depending on the list it is exported from. */
    private const COLUMNS = [
        'number' => ['Number', 'Journal Entry'],
        'party' => ['Partner', 'Customer/Vendor', 'Vendor', 'Customer', 'Invoice Partner Display Name'],
        'journal' => ['Journal'],
        'date' => ['Date', 'Accounting Date'],
        'bill_date' => ['Invoice/Bill Date', 'Bill Date', 'Invoice Date'],
        'reference' => ['Reference', 'Bill Reference', 'Memo'],
        'tax' => ['Tax Signed', 'Tax'],
        'total' => ['Total in Currency Signed', 'Total Signed', 'Amount Company Currency Signed', 'Amount Signed', 'Total', 'Amount'],
        'due' => ['Amount Due Signed', 'Amount Due'],
        'status' => ['Status In Payment', 'Payment Status', 'Status', 'State'],
    ];

    public const SHEETS = ['bills' => 'Bills or invoices', 'payments' => 'Payments', 'journal' => 'Journal entries'];

    /** @param  list<UploadedFile>  $files */
    public function add(array $files): Collection
    {
        $sheets = collect($files)->map(fn (UploadedFile $file): array => $this->read($file))
            // The journal repeats every bill and payment with fewer details, so it comes last.
            ->sortBy(fn (array $sheet): int => array_search($sheet['sheet'], array_keys(self::SHEETS), true))->values();

        return DB::transaction(function () use ($sheets): Collection {
            $imports = $sheets->map(fn (array $sheet): OdooImport => $this->store($sheet));
            $this->findPaidBills();
            $this->findRepeats();

            return $imports;
        });
    }

    private function read(UploadedFile $file): array
    {
        $name = $file->getClientOriginalName();

        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath(), [IOFactory::READER_XLSX, IOFactory::READER_XLS]);
            $reader->setReadDataOnly(true);
            $lines = $reader->load($file->getRealPath())->getActiveSheet()->toArray(null, false, false);
        } catch (Throwable) {
            $this->refuse("{$name} could not be read. Add the Excel file as it came from Odoo.");
        }

        $headings = array_map(fn ($heading): string => trim((string) $heading), array_shift($lines) ?? []);
        $at = [];
        foreach (self::COLUMNS as $column => $names) {
            foreach ($names as $heading) {
                if (($index = array_search($heading, $headings, true)) !== false) {
                    $at[$column] = $index;
                    break;
                }
            }
        }

        $sheet = match (true) {
            in_array('Debit', $headings, true) || ! isset($at['number'], $at['date'], $at['total'], $at['journal']) => null,
            in_array('Payment Method', $headings, true) => 'payments',
            isset($at['bill_date']) => 'bills',
            default => 'journal',
        };
        if (! $sheet) {
            $this->refuse("{$name} is not a list of bills, payments or journal entries that the ERP knows. It needs the columns Number, Date, Journal and the total.");
        }

        $rows = [];
        foreach ($lines as $line) {
            if (array_filter($line, fn ($value): bool => $value !== null && $value !== '') === []) {
                continue;
            }

            $row = array_map(fn (int $index) => $line[$index] ?? null, $at);
            foreach (['date', 'bill_date'] as $column) {
                if (isset($at[$column])) {
                    $row[$column] = $line[$at[$column]] = $this->date($row[$column], $name, count($rows) + 2);
                }
            }
            foreach (['number', 'party', 'journal', 'reference', 'status'] as $column) {
                $row[$column] = filled($row[$column] ?? null) ? trim(str_replace("\u{A0}", ' ', (string) $row[$column])) : null;
            }
            if (! is_numeric($row['total'])) {
                $this->refuse("{$name}, row ".(count($rows) + 2).' has no amount.');
            }

            $rows[] = ['values' => $row, 'original' => array_combine($headings, array_slice($line, 0, count($headings)))];
        }

        return compact('name', 'sheet', 'rows', 'file');
    }

    private function date(mixed $value, string $name, int $row): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return is_numeric($value) ? Date::excelToDateTimeObject((float) $value)->format('Y-m-d') : now()->parse((string) $value)->format('Y-m-d');
        } catch (Throwable) {
            $this->refuse("{$name}, row {$row} has a date that could not be read.");
        }
    }

    private function store(array $sheet): OdooImport
    {
        $counts = ['added' => 0, 'updated' => 0, 'repeated' => 0, 'sorted_before' => 0];
        $seen = [];
        $known = OdooEntry::query()->get()->keyBy('identity');

        foreach ($sheet['rows'] as $row) {
            $values = $this->values($sheet['sheet'], $row['values']);
            $contents = json_encode($row['original']);
            [$identity, $turn] = [$values['identity'], 1];

            // Rows with the same number but other contents are different entries. Identical rows are one.
            while (isset($seen[$identity]) && $seen[$identity] !== $contents) {
                $identity = sha1($values['identity'].'#'.++$turn);
            }
            if (isset($seen[$identity])) {
                $counts['repeated']++;

                continue;
            }
            $seen[$identity] = $contents;
            $values['identity'] = $identity;
            $entry = $known->get($identity) ?? new OdooEntry;

            if ($entry->exists && ($entry->sorted_by || $entry->state === OdooEntry::MOVED)) {
                $counts['sorted_before']++;

                continue;
            }

            $values['sheets'] = [$sheet['sheet'] => $row['original']] + ($entry->sheets ?? []);
            if ($entry->exists && $sheet['sheet'] === 'journal') {
                // The other sheets say more about bills and payments; the journal adds its own status and the text.
                $values = ['journal_status' => $values['journal_status'], 'sheets' => $values['sheets']] + ($entry->reference ? [] : ['reference' => $values['reference']])
                    + (isset($entry->sheets['bills']) || isset($entry->sheets['payments']) ? [] : $values);
            } elseif ($entry->exists && ! $values['reference']) {
                unset($values['reference']);
            }

            $entry->fill($values);
            if (in_array('Cancelled', [$entry->odoo_status, $entry->journal_status], true)) {
                $entry->fill(['state' => OdooEntry::NOT_NEEDED, 'note' => 'Cancelled in Odoo']);
            } elseif ((float) $entry->amount === 0.0) {
                $entry->fill(['state' => OdooEntry::NOT_NEEDED, 'note' => 'No amount']);
            }
            $counts[$entry->exists ? 'updated' : 'added'] += $entry->isDirty() || ! $entry->exists ? 1 : 0;
            $entry->save();
            $known->put($identity, $entry);
        }

        return OdooImport::create([
            'file_name' => mb_substr($sheet['name'], 0, 255), 'sheet' => $sheet['sheet'], 'rows' => count($sheet['rows']),
            'path' => $sheet['file']->store('accounts/odoo', 'local'), 'created_by' => auth()->id(),
        ] + $counts);
    }

    private function values(string $sheet, array $row): array
    {
        $total = round((float) $row['total'], 2);
        $status = match ($row['status']) {
            'Canceled' => 'Cancelled',
            default => $row['status'],
        };
        $sale = Str::contains((string) $row['journal'], ['Sale', 'Customer Invoice'], true) || preg_match('/^R?INV\//', (string) $row['number']);
        $kind = match (true) {
            $sheet === 'payments' => $total > 0 ? OdooEntry::RECEIPT : OdooEntry::PAYMENT,
            (bool) $sale => OdooEntry::SALE,
            $sheet === 'bills', preg_match('/^R?BILL\d*\//', (string) $row['number']) === 1 => OdooEntry::BILL,
            default => OdooEntry::JOURNAL,
        };

        // Odoo writes what is owed to vendors as a minus. Here a bill is a plus and a refund a minus.
        $sign = $kind === OdooEntry::BILL ? -1 : 1;
        $amount = in_array($kind, [OdooEntry::PAYMENT, OdooEntry::RECEIPT, OdooEntry::JOURNAL], true) ? abs($total) : $sign * $total;
        $amount = $amount == 0 ? 0.0 : $amount;

        // Odoo never gives a number like BILL/26-27/12/0096 twice in one journal. Others were typed by hand.
        $numbered = preg_match('/\/\d{3,}$/', (string) $row['number']) === 1;
        $identity = [$row['journal'], $row['number'], ...($numbered ? [] : [$row['date'], number_format(abs($total), 2, '.', ''), $row['number'] ? '' : $row['party']])];

        return [
            'identity' => sha1(mb_strtolower(implode('|', $identity))), 'kind' => $kind,
            'journal' => $row['journal'], 'number' => $row['number'], 'party' => $row['party'], 'reference' => $row['reference'],
            'entry_date' => $row['date'] ?? $row['bill_date'] ?? $this->refuse("{$row['number']} has no date."), 'amount' => $amount,
        ] + ($sheet === 'journal' ? ['journal_status' => $status] : ['odoo_status' => $status])
            + (isset($row['bill_date']) ? ['bill_date' => $row['bill_date']] : [])
            + (is_numeric($row['tax'] ?? null) ? ['tax' => $sign * (float) $row['tax'] + 0] : [])
            + (is_numeric($row['due'] ?? null) ? ['amount_due' => abs((float) $row['due'])] : []);
    }

    /** Payments whose bill is known, so that only payments without a bill are left to sort. */
    private function findPaidBills(): void
    {
        $bills = OdooEntry::query()->where('kind', OdooEntry::BILL)->where('state', '!=', OdooEntry::NOT_NEEDED)->where('amount', '>', 0)->get();
        $payments = OdooEntry::query()->where('kind', OdooEntry::PAYMENT)->where('state', OdooEntry::TO_SORT)->whereNull('sorted_by')
            ->get()->reject(fn (OdooEntry $entry): bool => $entry->isDraft() || $entry->not_a_repeat || ! $entry->party);
        $byNumber = $bills->groupBy(fn (OdooEntry $bill): string => $bill->number.'|'.self::name($bill->party));
        $sum = fn (OdooEntry $entry): string => self::name($entry->party).'|'.$entry->amount;

        foreach ($payments as $key => $payment) {
            preg_match_all('/R?BILL\d*\/\d{2}-\d{2}\/\d{2}\/\d+/', (string) $payment->reference, $numbers);
            $found = collect($numbers[0])->map(fn (string $number) => $byNumber->get($number.'|'.self::name($payment->party)));

            if ($found->isNotEmpty() && $found->every(fn ($match): bool => $match?->count() === 1)) {
                $payment->update(['state' => OdooEntry::PAID_A_BILL, 'paid_entry_id' => $found[0][0]->id, 'note' => $found->count() > 1 ? 'Names these bills: '.implode(', ', $numbers[0]) : 'Names this bill']);
                $payments->forget($key);
            }
        }

        // Otherwise only when one bill and one payment of that name have this amount.
        $taken = OdooEntry::query()->whereNotNull('paid_entry_id')->pluck('paid_entry_id')->flip();
        $open = $bills->filter(fn (OdooEntry $bill): bool => $bill->party && in_array($bill->odoo_status, ['Paid', 'In Payment'], true) && ! $taken->has($bill->id))->groupBy($sum);
        foreach ($payments->groupBy($sum) as $key => $same) {
            if ($same->count() === 1 && $open->get($key)?->count() === 1) {
                $same->first()->update(['state' => OdooEntry::PAID_A_BILL, 'paid_entry_id' => $open[$key][0]->id, 'note' => 'Same name and amount']);
            }
        }
    }

    /** Entries that look like another one. They are only marked: a person decides. */
    private function findRepeats(): void
    {
        $entries = OdooEntry::query()->whereIn('kind', [OdooEntry::BILL, OdooEntry::PAYMENT])->where('state', '!=', OdooEntry::NOT_NEEDED)->whereNotNull('party')->orderBy('entry_date')->orderBy('id')->get();

        foreach ($entries->groupBy(fn (OdooEntry $entry): string => $entry->kind.'|'.self::name($entry->party)) as $group) {
            foreach ($group as $entry) {
                if ($entry->state !== OdooEntry::TO_SORT || $entry->not_a_repeat) {
                    continue;
                }

                $like = $group->first(fn (OdooEntry $other): bool => $other->isNot($entry) && abs((float) $other->amount - (float) $entry->amount) <= 1
                    && ($entry->isDraft() && ! $other->isDraft()
                        ? $entry->entry_date->diffInDays($other->entry_date, true) <= 15
                        : $entry->entry_date->isSameDay($other->entry_date) && $entry->isDraft() === $other->isDraft() && $other->id < $entry->id && ! $this->differ($entry, $other)));
                if ($entry->looks_like_id !== $like?->id) {
                    $entry->update(['looks_like_id' => $like?->id]);
                }
            }
        }
    }

    /** Both name a bill, and not the same one. */
    private function differ(OdooEntry $one, OdooEntry $other): bool
    {
        $numbers = function (OdooEntry $entry): array {
            preg_match_all('/[A-Za-z0-9\/-]*\d{2,}[A-Za-z0-9\/-]*/', (string) $entry->reference, $found);

            return $found[0];
        };
        [$a, $b] = [$numbers($one), $numbers($other)];

        return $a !== [] && $b !== [] && $a !== $b;
    }

    public static function name(?string $name): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $name));
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['files' => $message]);
    }
}
