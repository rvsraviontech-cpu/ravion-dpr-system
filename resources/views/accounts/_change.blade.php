{{-- Edit and Delete beside a bill in a list, while the modules are tested. --}}
@if(\App\Support\TestingMode::on() && auth()->user()->hasPermission('accounts.manage'))
    <span class="inline-flex items-center gap-1 align-middle">
        @if($to = \App\Support\TestingMode::editUrl($bill))<a href="{{ $to }}" class="action-icon" title="Edit" aria-label="Edit {{ $bill->number }}"><x-action-icon name="edit" /></a>@endif
        <x-testing-delete :url="route('accounts.bills.destroy', $bill)" :ask="\App\Support\TestingMode::question($bill)" />
    </span>
@endif
