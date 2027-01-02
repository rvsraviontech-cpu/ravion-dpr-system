<form method="POST" action="{{ route('accounts.approvals.approve') }}" class="space-y-2">
    @csrf
    @method('PATCH')
    <input type="hidden" name="only" value="{{ $bill->id }}">
    <input type="hidden" name="left[{{ $bill->id }}]" value="{{ $bill->to_release }}">
    <label class="block text-sm font-semibold text-brand">Approve ₹<input type="number" name="amounts[{{ $bill->id }}]" required step="0.01" min="0.01" max="{{ $bill->to_release }}" value="{{ $bill->to_release }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
    <label class="block text-sm font-semibold text-brand">Remark for Accounts<input type="text" name="notes[{{ $bill->id }}]" maxlength="500" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
    <button class="btn btn-success w-full min-h-11">Approve</button>
</form>
@include('accounts._reason', ['action' => route('accounts.approvals.reject', $bill), 'button' => 'Reject', 'label' => 'Why? Accounts sees this.'])
