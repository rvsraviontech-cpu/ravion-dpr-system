<?php

namespace App\Http\Controllers\Accounts;

use App\Exports\AccountsExport;
use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Models\Contractor;
use App\Models\OdooEntry;
use App\Models\OdooImport;
use App\Models\Project;
use App\Models\Vendor;
use App\Services\OdooHistoryService;
use App\Services\OdooSheetReader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

/** Everything from Odoo, to look up, and to bring into Accounts step by step. */
class OdooHistoryController extends Controller
{
    /** Extra choices of the status filter. */
    private const MARKED = ['repeats' => 'May be repeats', 'all' => 'All'];

    public function __construct(private OdooHistoryService $history) {}

    public function index(Request $request): View
    {
        $kind = array_key_exists((string) $request->input('kind'), OdooEntry::KINDS) ? $request->input('kind') : OdooEntry::BILL;
        $movable = in_array($kind, OdooEntry::MOVABLE, true);
        $query = $this->filtered($request, $kind);
        $entries = (clone $query)->with(['bills.project', 'paidEntry', 'looksLike'])->latest('entry_date')->latest('id')->paginate(50)->withQueryString();

        return view('accounts.odoo.index', [
            'kind' => $kind,
            'movable' => $movable,
            'state' => $this->state($request, $kind),
            'states' => array_combine(OdooEntry::STATES, OdooEntry::STATES) + self::MARKED,
            'entries' => $entries,
            'sites' => $entries->mapWithKeys(fn (OdooEntry $entry): array => [$entry->id => $entry->state === OdooEntry::TO_SORT && $movable ? $this->history->projectFor($entry)?->project_name : null]),
            'found' => ['count' => $entries->total(), 'amount' => (float) $query->sum('amount')],
            'counts' => OdooEntry::query()->selectRaw('kind, state, count(*) as entries, sum(amount) as amount')->groupBy('kind', 'state')->get()->groupBy('kind'),
            'repeats' => OdooEntry::query()->repeats()->selectRaw('kind, count(*) as entries')->groupBy('kind')->pluck('entries', 'kind'),
            'imports' => OdooImport::query()->with('creator')->latest('id')->take(12)->get(),
        ] + $this->choices());
    }

    public function export(Request $request)
    {
        $kind = array_key_exists((string) $request->input('kind'), OdooEntry::KINDS) ? $request->input('kind') : OdooEntry::BILL;

        return Excel::download(AccountsExport::odoo($this->filtered($request, $kind)->with('bills.project')->orderBy('entry_date')->orderBy('id')->get()), 'odoo-'.$kind.'-'.today()->format('Y-m-d').'.xlsx');
    }

    public function show(OdooEntry $entry): View
    {
        $entry->load(['bills.project', 'paidEntry', 'payments', 'looksLike', 'sorter']);
        $sorting = $entry->isMovable() && $entry->state === OdooEntry::TO_SORT;
        $last = $sorting ? $this->history->lastBill($entry) : null;

        return view('accounts.odoo.show', [
            'entry' => $entry,
            'sorting' => $sorting,
            'project' => $sorting ? $this->history->projectFor($entry) : null,
            'payee' => $sorting ? $this->history->payeeFor($entry) : null,
            'cost' => $last ? OdooHistoryService::costOf($last) : null,
            'category' => $last?->category,
            'already' => $sorting ? $this->history->alreadyInErp($entry) : [],
            'next' => OdooEntry::query()->where('kind', $entry->kind)->where('state', OdooEntry::TO_SORT)
                ->where(fn (Builder $query) => $query->whereDate('entry_date', '<', $entry->entry_date)->orWhere(fn (Builder $same) => $same->whereDate('entry_date', $entry->entry_date)->where('id', '<', $entry->id)))
                ->latest('entry_date')->latest('id')->first(),
        ] + $this->choices());
    }

    public function import(Request $request, OdooSheetReader $reader): RedirectResponse
    {
        $request->validate(['files' => ['required', 'array', 'max:10'], 'files.*' => ['file', 'mimes:xlsx,xls', 'max:10240']],
            ['files.required' => 'Choose the Excel sheets from Odoo.', 'files.*.mimes' => 'Only Excel sheets can be added.', 'files.*.max' => 'Each sheet may be up to 10 MB.', 'files.*.uploaded' => 'A sheet could not be uploaded. Try it on its own.']);
        $imports = $reader->add($request->file('files'));

        return redirect()->route('accounts.odoo.index')->with('success', $imports->map(fn (OdooImport $import): string => "{$import->file_name}: {$import->rows} rows, {$import->added} new, {$import->updated} completed"
            .($import->repeated ? ", {$import->repeated} exact repeats left out" : '').($import->sorted_before ? ", {$import->sorted_before} already sorted and not touched" : '').'.')->implode(' '));
    }

    public function move(Request $request, OdooEntry $entry): RedirectResponse
    {
        $data = $request->validate($this->rules() + [
            'date' => ['required', 'date', 'before_or_equal:today'],
            'left' => ['nullable', 'numeric', 'min:0'],
            'parts' => ['required', 'array', 'max:10'],
            'parts.*.project_id' => ['nullable', ...$this->projectRule()],
            'parts.*.amount' => ['nullable', 'numeric'],
        ], $this->messages());
        $parts = array_values(array_filter($data['parts'], fn (array $part): bool => (float) ($part['amount'] ?? 0) !== 0.0));

        foreach ($parts as $part) {
            if (! filled($part['project_id'] ?? null)) {
                return back()->withInput()->withErrors(['parts' => 'Choose the project for each amount, or Head Office.']);
            }
        }

        $bills = $this->history->move($entry, $data, $parts, $request->user());

        return redirect()->route('accounts.odoo.show', $entry)->with('success', "{$entry->title} is now ".$bills->pluck('number')->implode(', ').' in the ERP.');
    }

    public function moveSeveral(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + $this->entriesRule() + ['project' => ['required', ...($request->input('project') === 'named' ? [] : $this->projectRule())]],
            $this->messages() + ['project.required' => 'Choose the project.']);
        [$moved, $left] = DB::transaction(fn (): array => $this->history->moveSeveral($this->chosen($data['entries']), $data, $data['project'], $request->user()));

        return back()->with($moved ? 'success' : 'error', $moved.' moved into the ERP.'.($left ? ' Left out, open them one by one: '
            .collect($left)->map(fn (array $titles, string $why): string => implode(', ', array_slice($titles, 0, 10)).(count($titles) > 10 ? ' and '.(count($titles) - 10).' more' : '')." ({$why})")->implode('; ').'.' : ''));
    }

    public function sort(Request $request): RedirectResponse
    {
        $data = $request->validate($this->entriesRule() + ['action' => ['required', Rule::in(['not_needed', 'paid_a_bill', 'not_a_repeat', 'undo'])], 'note' => ['nullable', 'string', 'max:500']], $this->messages());
        $entries = $this->chosen($data['entries']);
        $user = $request->user();

        DB::transaction(fn () => $entries->each(fn (OdooEntry $entry) => match ($data['action']) {
            'not_needed' => $this->history->notNeeded($entry, $user, $data['note'] ?? null),
            'paid_a_bill' => $this->history->paidABill($entry, $user, $data['note'] ?? null),
            'not_a_repeat' => $this->history->notARepeat($entry),
            'undo' => $this->history->undo($entry, $user),
        }));

        $what = $entries->count() === 1 ? $entries->first()->title.' is' : $entries->count().' entries are';

        return back()->with('success', $what.match ($data['action']) {
            'not_needed' => ' marked as not needed.',
            'paid_a_bill' => ' marked as the payment of a bill in the list.',
            'not_a_repeat' => ' not a repeat, so it can be moved.',
            'undo' => ' back in the list to sort.',
        });
    }

    /* ------------------------------------------------------------ Shared */

    private function rules(): array
    {
        return [
            'cost' => ['required', Rule::in(array_keys(OdooHistoryService::COSTS))],
            'category' => ['nullable', 'required_if:cost,other', 'string', 'max:100'],
            'payee' => ['nullable', 'string', 'regex:/^(each|name|(vendor|contractor)-\d+)$/'],
        ];
    }

    private function entriesRule(): array
    {
        return ['entries' => ['required', 'array', 'max:200'], 'entries.*' => ['integer', 'exists:odoo_entries,id']];
    }

    /** A project, or 0 for the Head Office. */
    private function projectRule(): array
    {
        return [Rule::in(Project::query()->pluck('id')->push(0)->map(fn ($id): string => (string) $id)->all())];
    }

    private function messages(): array
    {
        return [
            'entries.required' => 'Tick at least one entry.', 'cost.required' => 'Choose what kind of cost it is.',
            'category.required_if' => 'Write what it was for, such as Electricity or Salary.', 'date.before_or_equal' => 'The date cannot be after today.',
        ];
    }

    private function chosen(array $ids)
    {
        return OdooEntry::query()->whereKey($ids)->orderBy('id')->get();
    }

    private function choices(): array
    {
        return [
            'costs' => array_map(fn (array $cost): string => $cost[0], OdooHistoryService::COSTS),
            'projects' => Project::query()->orderBy('project_name')->pluck('project_name', 'id'),
            'vendors' => Vendor::query()->orderBy('vendor_name')->pluck('vendor_name', 'id'),
            'contractors' => Contractor::query()->orderBy('contractor_name')->pluck('contractor_name', 'id'),
            'categories' => AccountBill::query()->where('kind', AccountBill::OTHER)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')
                ->merge(config('accounts.categories'))->unique()->values(),
        ];
    }

    private function state(Request $request, string $kind): string
    {
        $state = (string) $request->input('state');

        return in_array($state, [...OdooEntry::STATES, ...array_keys(self::MARKED)], true) ? $state : (in_array($kind, OdooEntry::MOVABLE, true) ? OdooEntry::TO_SORT : 'all');
    }

    private function filtered(Request $request, string $kind): Builder
    {
        $state = $this->state($request, $kind);

        return OdooEntry::query()->where('kind', $kind)
            ->when($state === 'repeats', fn (Builder $query) => $query->repeats())
            ->when(in_array($state, OdooEntry::STATES, true), fn (Builder $query) => $query->where('state', $state))
            ->when($request->date('from'), fn (Builder $query, $date) => $query->whereDate('entry_date', '>=', $date))
            ->when($request->date('to'), fn (Builder $query, $date) => $query->whereDate('entry_date', '<=', $date))
            ->when($request->input('party'), fn (Builder $query, $party) => $query->where('party', $party))
            ->when(trim((string) $request->input('search')), fn (Builder $query, $search) => $query->where(fn (Builder $any) => $any
                ->where('party', 'like', "%{$search}%")->orWhere('number', 'like', "%{$search}%")->orWhere('reference', 'like', "%{$search}%")
                ->when(is_numeric(str_replace(',', '', $search)), fn (Builder $amount) => $amount->orWhere('amount', str_replace(',', '', $search)))));
    }
}
