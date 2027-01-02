<form method="POST" action="{{ route('accounts.approvals.approve', $bill) }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="amount" value="{{ $bill->amount }}">
    <button class="btn btn-success w-full min-h-11">Approve {{ rupees($bill->amount) }}</button>
</form>
@include('accounts._reason', ['action' => route('accounts.approvals.reject', $bill), 'button' => 'Reject', 'label' => 'Why? The accountant sees this.'])
