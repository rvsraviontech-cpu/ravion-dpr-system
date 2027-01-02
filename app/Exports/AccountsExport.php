<?php

namespace App\Exports;

use App\Models\AccountBill;
use App\Models\AccountPayment;
use App\Models\AccountPaymentLine;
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

    public static function bills(Collection $bills): self
    {
        return new self(
            ['ERP number', 'Type', 'Bill date', 'Bill number', 'To', 'Project', 'For', 'Before GST', 'GST', 'Amount', 'Paid', 'Left to pay', 'Due date', 'Status', 'Approval', 'Description'],
            $bills->map(fn (AccountBill $bill): array => [
                $bill->number, $bill->kind, $bill->bill_date->format('d-m-Y'), $bill->bill_number, $bill->payee_name, $bill->place, $bill->category,
                ...($bill->receipts->isEmpty() ? [null, null] : [
                    (float) $bill->amount - (float) $bill->receipts->sum('tax_amount'), (float) $bill->receipts->sum('tax_amount'),
                ]),
                (float) $bill->amount, (float) $bill->paid_amount, $bill->balance, $bill->due_date->format('d-m-Y'), $bill->state, $bill->approval, $bill->description,
            ])->all(),
            ['H', 'I', 'J', 'K', 'L'],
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
