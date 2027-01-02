<?php

namespace App\Exports;

use App\Models\AccountBill;
use App\Models\AccountPayment;
use App\Models\AccountPaymentLine;
use App\Models\OdooEntry;
use App\Services\ProjectCostService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Bills or payments as one Excel sheet, for the chartered accountant. */
class AccountsExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithStyles
{
    private function __construct(private array $headings, private array $rows, private array $moneyColumns) {}

    /** What every client owes. The money paid out is added for those who may see project costs. */
    public static function collections(Collection $rows, bool $withCost): self
    {
        return new self(
            ['Project', 'Client', 'Agreed', 'Received', 'Due now', 'Of it late', 'Days late', 'Left in all', ...($withCost ? ['Paid out', 'Our money in it', 'Bills not paid yet'] : [])],
            $rows->map(fn (array $row): array => [
                $row['project']->project_name, $row['project']->client_name, $row['total'], $row['received'], $row['due'], $row['late_amount'], $row['late'], $row['left'],
                ...($withCost ? [$row['paid_out'], $row['own'], $row['unpaid']] : []),
            ])->all(),
            ['C', 'D', 'E', 'F', 'H', 'I', 'J', 'K'],
        );
    }

    public static function bills(Collection $bills): self
    {
        return new self(
            ['ERP number', 'Type', 'Bill date', 'Bill number', 'To', 'Project', 'For', 'Moved from', 'Before GST', 'GST', 'Amount', 'Paid', 'Left to pay', 'Pay by', 'Status', 'Approval', 'Description'],
            $bills->map(fn (AccountBill $bill): array => [
                $bill->number, $bill->kind, $bill->bill_date->format('d-m-Y'), $bill->bill_number, $bill->payee_name, $bill->place, $bill->category,
                $bill->isMove() ? ($bill->fromProject?->project_name ?? 'Head Office') : null,
                ...($bill->receipts->isEmpty() ? [null, null] : [
                    (float) $bill->amount - (float) $bill->receipts->sum('tax_amount'), (float) $bill->receipts->sum('tax_amount'),
                ]),
                (float) $bill->amount, (float) $bill->paid_amount, $bill->balance, $bill->due_date->format('d-m-Y'), $bill->state, $bill->approval, $bill->description,
            ])->all(),
            ['I', 'J', 'K', 'L', 'M'],
        );
    }

    /** One row per bill paid, so that each amount has its project. */
    public static function payments(Collection $payments): self
    {
        return new self(
            ['ERP number', 'Paid on', 'To', 'Paid from', 'How', 'Reference', 'For bill', 'Vendor bill number', 'Project', 'For', 'Amount', 'Status', 'Recorded by', 'Note'],
            $payments->flatMap(fn (AccountPayment $payment) => $payment->lines->map(fn (AccountPaymentLine $line): array => [
                $payment->number, $payment->paid_on->format('d-m-Y'), $payment->payee_name, $payment->account?->name, $payment->method, $payment->reference,
                $line->bill->number, $line->bill->bill_number, $line->bill->place, $line->bill->category, (float) $line->amount, $payment->status, $payment->creator?->name, $payment->note,
            ]))->all(),
            ['K'],
        );
    }

    /** One row per bill and item, so that the prices can be sorted and compared in Excel. */
    public static function itemPrices(Collection $purchases, Collection $items): self
    {
        $last = $items->keyBy('last.key');

        return new self(
            ['Item', 'Trade', 'Main category', 'Sub category', 'Bill date', 'Price', 'Unit', 'Quantity', 'Amount with GST', 'Vendor', 'Project', 'Bill number', 'ERP number', 'Last price', 'Price before', 'Change'],
            $purchases->sortBy([['name', 'asc'], ['key', 'asc'], ['date', 'asc']])->map(fn (array $row): array => [
                $row['name'], ...$row['path'], $row['date']->format('d-m-Y'), $row['price'], $row['unit'], $row['quantity'], $row['amount'], $row['vendor'], $row['project'],
                (string) $row['bill']->bill_number, $row['bill']->number, $last[$row['key']]['last']['price'], $last[$row['key']]['before']['price'] ?? null, $last[$row['key']]['change'],
            ])->values()->all(),
            ['F', 'I', 'N', 'O', 'P'],
        );
    }

    /** One row per item or other cost of each project. */
    public static function spending(Collection $lines, Collection $projects): self
    {
        return new self(
            ['Project', 'Type of cost', 'Trade', 'Main category', 'Sub category', 'Item or cost', 'Quantity', 'Unit', 'Amount with GST'],
            $lines->groupBy(fn (array $line): string => implode('|', [(int) $line['project_id'], $line['group'], $line['key'] ?? $line['heading']]))
                ->map(fn (Collection $rows): array => [
                    $projects[$rows[0]['project_id']] ?? 'Head Office', ProjectCostService::GROUPS[$rows[0]['group']], ...($rows[0]['path'] ?? ['', '', '']), $rows[0]['name'],
                    $rows[0]['key'] ? round($rows->sum('quantity'), 3) : null, $rows[0]['unit'], round($rows->sum('amount'), 2),
                ])->filter(fn (array $row): bool => $row[8] != 0)->sortBy([[0, 'asc'], [1, 'asc'], [2, 'asc'], [3, 'asc'], [4, 'asc']])->values()->all(),
            ['I'],
        );
    }

    /** Entries from Odoo as they were there, and what became of each. */
    public static function odoo(Collection $entries): self
    {
        return new self(
            ['Date', 'Bill date', 'Number', 'Journal', 'Name', 'Reference', 'Amount', 'GST', 'Status in Odoo', 'Sorted as', 'In the ERP', 'Project', 'Note'],
            $entries->map(fn (OdooEntry $entry): array => [
                $entry->entry_date->format('d-m-Y'), $entry->bill_date?->format('d-m-Y'), $entry->number, $entry->journal, $entry->party, $entry->reference,
                (float) $entry->amount, $entry->tax === null ? null : (float) $entry->tax, $entry->odoo_status ?? $entry->journal_status, $entry->state,
                $entry->bills->pluck('number')->implode(', '), $entry->bills->pluck('place')->implode(', '), $entry->note,
            ])->all(),
            ['G', 'H'],
        );
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function columnFormats(): array
    {
        return array_fill_keys($this->moneyColumns, '#,##0.00');
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true]]];
    }

    /** Typed text stays text: a long UPI reference is not rounded, and nothing typed runs as a formula. */
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
