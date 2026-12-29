@extends('layouts.app')

@section('content')

@php
    $showRates = \App\Support\ProjectAccess::canSeeLabourRates();
@endphp
<div class="mx-auto space-y-6">

    {{-- Page Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="tracking-tight text-2xl font-bold text-gray-900">
                    Labour Attendance
                </h1>

                @php
                    $statusClasses = match ($labourAttendance->status) {
                        'approved' => 'border-green-200 bg-green-50 text-green-700',
                        'submitted' => 'border-blue-200 bg-blue-50 text-blue-700',
                        'rejected' => 'border-red-200 bg-red-50 text-red-700',
                        'reopened' => 'border-amber-200 bg-amber-50 text-amber-700',
                        default => 'border-gray-200 bg-gray-50 text-gray-700',
                    };
                @endphp

                <span class="inline-flex rounded-full border px-3 py-1 text-xs font-semibold {{ $statusClasses }}">
                    {{ $labourAttendance->display_status }}
                </span>

                @if ((int) $labourAttendance->revision_number > 0)
                    <span class="inline-flex rounded-full border border-purple-200 bg-purple-50 px-3 py-1 text-xs font-semibold text-purple-700">
                        Revision {{ $labourAttendance->revision_number }}
                    </span>
                @else
                    <span class="inline-flex rounded-full border border-gray-200 bg-gray-50 px-3 py-1 text-xs font-semibold text-gray-600">
                        Original
                    </span>
                @endif
            </div>

            <p class="mt-2 text-sm text-gray-600">
                Attendance Number:
                <span class="font-semibold text-gray-900">
                    {{ $labourAttendance->attendance_number }}
                </span>
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a
                href="{{ route('labour-attendances.index') }}"
                class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50"
            >
                Back to Attendance
            </a>

            @if ($labourAttendance->canBeEdited())
                <a
                    href="{{ route('labour-attendances.edit', $labourAttendance) }}"
                    class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold shadow-sm transition border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"
                >
                    Edit Attendance
                </a>
            @endif
        </div>
    </div>

    {{-- Flash Messages --}}
    @if (session('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3">
            <p class="text-sm font-semibold text-red-800">
                Please correct the following:
            </p>

            <ul class="mt-2 list-inside list-disc space-y-1 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Attendance Information --}}
    <div>
        <div class="sheet-title">
            <h2>
                Attendance Information
            </h2>
        </div>

        <dl class="sheet-details">
            <dt>Project</dt>
            <dd>
                <p>
                    {{ $labourAttendance->project?->project_name ?? '—' }}
                </p>

                <p class="text-xs text-gray-500">
                    {{ $labourAttendance->project?->project_code ?? '—' }}
                </p>
            </dd>

            <dt>Attendance Date</dt>
            <dd>{{ $labourAttendance->attendance_date?->format('d M Y') ?? '—' }}</dd>

            <dt>Shift</dt>
            <dd>{{ $labourAttendance->shift?->name ?? 'General' }}</dd>

            <dt>Recorded By</dt>
            <dd>{{ $labourAttendance->recordedBy?->name ?? '—' }}</dd>

            <dt>Status</dt>
            <dd>{{ $labourAttendance->display_status }}</dd>

            <dt>Revision</dt>
            <dd>{{ $labourAttendance->revision_label }}</dd>

            <dt>Active Status</dt>
            <dd>
                <p class="mt-1 text-sm font-semibold {{ $labourAttendance->is_active ? 'text-green-700' : 'text-red-700' }}">
                    {{ $labourAttendance->is_active ? 'Active' : 'Inactive' }}
                </p>
            </dd>

            <dt>Created At</dt>
            <dd>{{ $labourAttendance->created_at?->format('d M Y, h:i A') ?? '—' }}</dd>

            @if ($labourAttendance->remarks)
                <dt>Remarks</dt>
                <dd class="sheet-wide whitespace-pre-line">{{ $labourAttendance->remarks }}</dd>
            @endif
        </dl>
    </div>

    {{-- Attendance Summary --}}
    <dl class="sheet-details">
        <dt>Total Labour</dt>
        <dd>{{ number_format($labourAttendance->total_labours) }}</dd>

        <dt>Present</dt>
        <dd class="text-green-800">{{ number_format($labourAttendance->present_count) }}</dd>

        <dt>Absent</dt>
        <dd class="text-red-800">{{ number_format($labourAttendance->absent_count) }}</dd>

        <dt>Half Day</dt>
        <dd class="text-amber-800">{{ number_format($labourAttendance->half_day_count) }}</dd>

        <dt>Leave</dt>
        <dd class="text-blue-800">{{ number_format($labourAttendance->leave_count) }}</dd>

        <dt>Normal Hours</dt>
        <dd>{{ number_format((float) $labourAttendance->total_normal_hours, 2) }}</dd>

        <dt>OT Hours</dt>
        <dd>{{ number_format((float) $labourAttendance->total_ot_hours, 2) }}</dd>
    </dl>

    {{-- Workflow Information --}}
    @if (
        $labourAttendance->submitted_at
        || $labourAttendance->approved_at
        || $labourAttendance->rejected_at
        || $labourAttendance->reopened_at
    )
        <div>
            <div class="sheet-title">
                <h2>
                    Workflow History
                </h2>
            </div>

            <dl class="sheet-details">
                @if ($labourAttendance->submitted_at)
                    <dt>Submitted</dt>
                    <dd>
                        <p>
                            {{ $labourAttendance->submittedBy?->name ?? '—' }}
                        </p>

                        <p class="text-xs text-gray-500">
                            {{ $labourAttendance->submitted_at->format('d M Y, h:i A') }}
                        </p>
                    </dd>
                @endif

                @if ($labourAttendance->approved_at)
                    <dt>Approved</dt>
                    <dd>
                        <p class="text-green-700">
                            {{ $labourAttendance->approvedBy?->name ?? '—' }}
                        </p>

                        <p class="text-xs text-gray-500">
                            {{ $labourAttendance->approved_at->format('d M Y, h:i A') }}
                        </p>
                    </dd>
                @endif

                @if ($labourAttendance->rejected_at)
                    <dt>Rejected</dt>
                    <dd>
                        <p class="text-red-700">
                            {{ $labourAttendance->rejectedBy?->name ?? '—' }}
                        </p>

                        <p class="text-xs text-gray-500">
                            {{ $labourAttendance->rejected_at->format('d M Y, h:i A') }}
                        </p>
                    </dd>
                @endif

                @if ($labourAttendance->reopened_at)
                    <dt>Reopened</dt>
                    <dd>
                        <p class="text-amber-700">
                            {{ $labourAttendance->reopenedBy?->name ?? '—' }}
                        </p>

                        <p class="text-xs text-gray-500">
                            {{ $labourAttendance->reopened_at->format('d M Y, h:i A') }}
                        </p>
                    </dd>
                @endif
            </dl>

            @if ($labourAttendance->rejection_reason)
                <dl class="sheet-details mt-3">
                    <dt>Rejection Reason</dt>
                    <dd class="whitespace-pre-line">{{ $labourAttendance->rejection_reason }}</dd>
                </dl>
            @endif

            @if ($labourAttendance->reopen_reason)
                <dl class="sheet-details mt-3">
                    <dt>Reopen Reason</dt>
                    <dd class="whitespace-pre-line">{{ $labourAttendance->reopen_reason }}</dd>
                </dl>
            @endif
        </div>
    @endif

    {{-- Labour Attendance Details --}}
    <div>
        <div class="sheet-title flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2>
                    Labour Attendance Details
                </h2>

                <p>
                    {{ $labourAttendance->details->count() }}
                    labour record{{ $labourAttendance->details->count() === 1 ? '' : 's' }}
                </p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="sheet">
                <thead>
                    <tr>
                        <th class="whitespace-nowrap">
                            #
                        </th>

                        <th class="whitespace-nowrap">
                            Labour
                        </th>

                        <th class="whitespace-nowrap">
                            Category
                        </th>

                        <th class="whitespace-nowrap">
                            Trade / Type
                        </th>

                        <th class="whitespace-nowrap">
                            Designation
                        </th>

                        <th class="whitespace-nowrap">
                            Contractor
                        </th>

                        <th class="whitespace-nowrap">
                            Status
                        </th>

                        <th class="sheet-num whitespace-nowrap">
                            Normal Hours
                        </th>

                        <th class="sheet-num whitespace-nowrap">
                            OT Hours
                        </th>

                        @if($showRates)
                        <th class="sheet-num whitespace-nowrap">
                            OT Amount
                        </th>
                        @endif

                        <th>
                            Remarks
                        </th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($labourAttendance->details as $detail)
                        @php
                            $statusCode = strtoupper(
                                trim((string) ($detail->attendanceStatus?->code ?? ''))
                            );

                            $detailStatusClasses = match ($statusCode) {
                                'P', 'PRESENT' =>
                                    'border-green-200 bg-green-50 text-green-700',

                                'A', 'ABSENT' =>
                                    'border-red-200 bg-red-50 text-red-700',

                                'HD', 'HALF_DAY', 'HALFDAY' =>
                                    'border-amber-200 bg-amber-50 text-amber-700',

                                'L', 'LEAVE' =>
                                    'border-blue-200 bg-blue-50 text-blue-700',

                                default =>
                                    'border-gray-200 bg-gray-50 text-gray-700',
                            };
                        @endphp

                        <tr class="align-top">
                            <td class="whitespace-nowrap">
                                {{ $loop->iteration }}
                            </td>

                            <td>
                                <p>
                                    {{ $detail->labour?->full_name ?? '—' }}
                                </p>

                                <p class="mt-1 text-xs text-gray-500">
                                    {{ $detail->labour?->labour_code ?? '—' }}
                                </p>
                            </td>

                            <td class="whitespace-nowrap">
                                {{ $detail->labourCategory?->category_name ?? '—' }}
                            </td>

                            <td class="whitespace-nowrap">
                                {{ $detail->labourType?->labour_type_name ?? '—' }}
                            </td>

                            <td class="whitespace-nowrap">
                                {{ $detail->designationRole?->name ?? '—' }}
                            </td>

                            <td class="whitespace-nowrap">
                                {{ $detail->contractor?->contractor_name ?? 'Direct Labour' }}
                            </td>

                            <td class="whitespace-nowrap">
                                <span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold {{ $detailStatusClasses }}">
                                    {{ $detail->attendanceStatus?->name
                                        ?? $detail->attendanceStatus?->short_name
                                        ?? '—' }}
                                </span>
                            </td>

                            <td class="sheet-num whitespace-nowrap">
                                {{ number_format((float) $detail->normal_hours, 2) }}
                            </td>

                            <td class="sheet-num whitespace-nowrap">
                                {{ number_format((float) $detail->ot_hours, 2) }}
                            </td>

                            @if($showRates)
                            <td class="sheet-num whitespace-nowrap">
                                ₹{{ number_format((float) ($detail->ot_amount ?? 0), 2) }}
                            </td>
                            @endif

                            <td>
                                {{ $detail->remarks ?: '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $showRates ? 11 : 10 }}" class="sheet-mid">
                                <p>
                                    No labour attendance details found.
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>

                @if ($labourAttendance->details->isNotEmpty())
                    <tfoot>
                        <tr>
                            <td colspan="7" class="sheet-num font-semibold">
                                Totals
                            </td>

                            <td class="sheet-num whitespace-nowrap font-semibold">
                                {{ number_format((float) $labourAttendance->total_normal_hours, 2) }}
                            </td>

                            <td class="sheet-num whitespace-nowrap font-semibold">
                                {{ number_format((float) $labourAttendance->total_ot_hours, 2) }}
                            </td>

                            @if($showRates)
                            <td class="sheet-num whitespace-nowrap font-semibold">
                                ₹{{ number_format((float) $labourAttendance->details->sum('ot_amount'), 2) }}
                            </td>
                            @endif

                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    {{-- Workflow Actions --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="text-base font-semibold text-gray-900">
            Workflow Actions
        </h2>

        <div class="mt-4 flex flex-wrap gap-3">
            @if ($labourAttendance->canBeSubmitted())
                <form
                    method="POST"
                    action="{{ route('labour-attendances.submit', $labourAttendance) }}"
                >
                    @csrf
                    @method('PATCH')

                    <button
                        type="submit"
                        onclick="return confirm('Submit this attendance sheet for approval?');"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold shadow-sm transition bg-brand text-white hover:bg-brand-hover"
                    >
                        Submit for Approval
                    </button>
                </form>
            @endif

            @if ($labourAttendance->canBeApproved())
                <form
                    method="POST"
                    action="{{ route('labour-attendances.approve', $labourAttendance) }}"
                >
                    @csrf
                    @method('PATCH')

                    <button
                        type="submit"
                        onclick="return confirm('Approve this attendance sheet?');"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold shadow-sm transition bg-green-700 text-white hover:bg-green-800"
                    >
                        Approve Attendance
                    </button>
                </form>
            @endif
        </div>

        @if ($labourAttendance->canBeRejected())
            <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-4">
                <form
                    method="POST"
                    action="{{ route('labour-attendances.reject', $labourAttendance) }}"
                    class="space-y-3"
                >
                    @csrf
                    @method('PATCH')

                    <div>
                        <label
                            for="rejection_reason"
                            class="mb-1 block text-sm font-semibold text-red-800"
                        >
                            Rejection Reason
                            <span class="text-red-600">*</span>
                        </label>

                        <textarea
                            id="rejection_reason"
                            name="rejection_reason"
                            rows="3"
                            required
                            maxlength="2000"
                            placeholder="Enter the reason for rejecting this attendance sheet."
                            class="block w-full rounded-lg border-red-300 text-sm shadow-sm focus:border-red-500 focus:ring-red-500"
                        >{{ old('rejection_reason') }}</textarea>
                    </div>

                    <button
                        type="submit"
                        onclick="return confirm('Reject this attendance sheet?');"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold shadow-sm transition border border-red-200 bg-white text-red-700 hover:bg-red-50"
                    >
                        Reject Attendance
                    </button>
                </form>
            </div>
        @endif

        @if ($labourAttendance->canBeReopened())
            <div class="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4">
                <form
                    method="POST"
                    action="{{ route('labour-attendances.reopen', $labourAttendance) }}"
                    class="space-y-3"
                >
                    @csrf
                    @method('PATCH')

                    <div>
                        <label
                            for="reopen_reason"
                            class="mb-1 block text-sm font-semibold text-amber-800"
                        >
                            Reason for Reopening
                            <span class="text-red-600">*</span>
                        </label>

                        <textarea
                            id="reopen_reason"
                            name="reopen_reason"
                            rows="3"
                            required
                            maxlength="2000"
                            placeholder="Explain why this approved attendance must be corrected."
                            class="block w-full rounded-lg border-amber-300 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500"
                        >{{ old('reopen_reason') }}</textarea>
                    </div>

                    <button
                        type="submit"
                        onclick="return confirm('Reopen this approved attendance sheet for correction?');"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold shadow-sm transition bg-brand text-white hover:bg-brand-hover"
                    >
                        Reopen for Correction
                    </button>
                </form>
            </div>
        @endif

        @if (
            ! $labourAttendance->canBeSubmitted()
            && ! $labourAttendance->canBeApproved()
            && ! $labourAttendance->canBeRejected()
            && ! $labourAttendance->canBeReopened()
        )
            <p class="mt-4 text-sm text-gray-500">
                No workflow actions are currently available for this attendance sheet.
            </p>
        @endif
    </div>

</div>
@endsection