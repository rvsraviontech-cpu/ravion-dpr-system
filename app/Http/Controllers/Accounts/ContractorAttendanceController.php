<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountFile;
use App\Models\Contractor;
use App\Models\ContractorJob;
use App\Models\Labour;
use App\Models\Project;
use App\Services\ContractorLabourService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A contractor's bill for labour, made from the approved attendance. */
class ContractorAttendanceController extends Controller
{
    public function __construct(private ContractorLabourService $labour) {}

    public function show(Request $request, Contractor $contractor): View|RedirectResponse
    {
        $unbilled = $this->labour->unbilled($contractor->id);
        $request->validate(['project_id' => ['nullable', 'exists:projects,id'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $projectId = $request->integer('project_id') ?: $unbilled->first()?->project_id;

        if (! $projectId) {
            return redirect()->route('accounts.contractors.show', $contractor)->with('error', 'There is no approved attendance to bill for this contractor.');
        }

        $here = $unbilled->firstWhere('project_id', $projectId);
        $from = date('Y-m-d', strtotime($request->input('from') ?: ($here->first_day ?? config('accounts.starts_on'))));
        $to = date('Y-m-d', strtotime($request->input('to') ?: ($here->last_day ?? 'today')));

        return view('accounts.contractors.attendance', $this->labour->attendance($contractor->id, $projectId, $from, $to) + [
            'contractor' => $contractor,
            'projectId' => $projectId,
            'from' => $from,
            'to' => $to,
            'projects' => Project::query()->orderBy('project_name')->pluck('project_name', 'id'),
            'jobs' => ContractorJob::query()->where('contractor_id', $contractor->id)->where('project_id', $projectId)->where('status', 'Open')->get()->mapWithKeys(fn (ContractorJob $job): array => [$job->id => "{$job->number}, {$job->name}"]),
        ]);
    }

    public function store(Request $request, Contractor $contractor): RedirectResponse
    {
        $data = $request->validate($this->choice() + [
            'total' => ['required', 'numeric'],
            'commission_percent' => ['nullable', 'numeric', 'between:0,100'],
            'hold_percent' => ['nullable', 'numeric', 'between:0,100'],
            'adjustment' => ['nullable', 'numeric', 'between:-9999999,9999999'],
            'adjustment_reason' => ['nullable', Rule::requiredIf(round((float) $request->input('adjustment'), 2) != 0), 'string', 'max:200'],
            'bill_number' => ['nullable', 'string', 'max:100'],
            'bill_date' => ['required', 'date', 'before_or_equal:today'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => AccountFile::RULES,
        ], [
            'labour.required' => 'Choose at least one labourer.',
            'adjustment_reason.required' => 'Write why the amount is corrected.',
        ] + BillController::fileMessages());

        $bill = DB::transaction(function () use ($request, $contractor, $data) {
            $bill = $this->labour->bill($contractor, (int) $data['project_id'], $data['from'], $data['to'], $data, [
                'bill_number' => filled($data['bill_number'] ?? null) ? trim($data['bill_number']) : null, 'bill_date' => $data['bill_date'],
            ]);
            AccountFile::keep($bill, $request->file('files', []));

            return $bill;
        });

        return redirect()->route('accounts.bills.show', $bill)->with('success', "{$bill->number} is made from the attendance.".($bill->approval === 'Waiting' ? ' It is waiting for the CEO’s approval.' : ''));
    }

    public function cover(Request $request, Contractor $contractor): RedirectResponse
    {
        $data = $request->validate($this->choice() + [
            'job_id' => ['required', Rule::exists('contractor_jobs', 'id')->where('contractor_id', $contractor->id)->where('project_id', $request->integer('project_id'))->where('status', 'Open')],
        ], ['labour.required' => 'Choose at least one labourer.', 'job_id.required' => 'Choose the contract that already pays for these days.']);
        $job = ContractorJob::findOrFail($data['job_id']);
        $days = $this->labour->cover($job, $data['from'], $data['to'], $data['labour']);

        return redirect()->route('accounts.contracts.show', $job)->with('success', "{$days} attendance days are covered by this contract and will not be billed.");
    }

    /** Days put under a contract by mistake can be billed again. */
    public function uncover(Request $request, ContractorJob $job): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
        $count = $this->labour->uncover($job, $data['from'], $data['to']);

        return back()->with('success', "{$count} days are taken out. They can be billed again.");
    }

    /** Day rates that are missing in Labour Master. A rate that exists is changed there. */
    public function rates(Request $request, Contractor $contractor): RedirectResponse
    {
        $rates = collect($request->validate([
            'rates' => ['required', 'array'], 'rates.*' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
        ], ['rates.*.gt' => 'A day rate has to be above zero.'])['rates'])->filter();

        $saved = DB::transaction(fn (): int => Labour::query()->where('contractor_id', $contractor->id)->whereKey($rates->keys())->get()
            ->filter(fn (Labour $labour): bool => $this->labour->rateMissing($labour))
            ->each(fn (Labour $labour) => $labour->forceFill(['wage_basis' => 'daily', 'current_daily_rate' => $rates[$labour->id], 'updated_by' => $request->user()->id])->save())
            ->count());

        return back()->with($saved ? 'success' : 'error', $saved ? "{$saved} day ".($saved === 1 ? 'rate is' : 'rates are').' saved in Labour Master.' : 'Enter a rate first.');
    }

    private function choice(): array
    {
        return [
            'project_id' => ['required', 'exists:projects,id'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'labour' => ['required', 'array'],
            'labour.*' => ['integer'],
        ];
    }
}
