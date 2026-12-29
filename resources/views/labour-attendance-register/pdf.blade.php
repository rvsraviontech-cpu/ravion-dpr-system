<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <title>
        Labour Attendance Register - {{ $periodLabel }}
    </title>

    <style>
        @include('pdf.sheet-styles')
        @page { margin: 22px 24px 34px; }
        .register { table-layout: fixed; margin-top: 0; }
        .dense .register th, .dense .register td { padding: 2px 1px; vertical-align: middle; }
        .dense .register .group td { padding: 3px 5px; }

        .labour-column {
            width: 21%;
            text-align: left;
            padding-left: 5px !important;
        }

        .sheet .day-column {
            text-align: center;
        }

        .sheet .summary-column {
            width: 4.5%;
            text-align: center;
        }

        .sheet .hours-column {
            width: 6%;
            text-align: right;
            padding-right: 4px !important;
        }

        .day-number {
            display: block;
            font-size: 7.5px;
            font-weight: 700;
        }

        .weekday {
            display: block;
            margin-top: 1px;
            font-size: 5.5px;
            font-weight: 400;
            color: #cbd5e1;
        }

        .sheet thead th.sunday {
            background: #b91c1c;
        }

        .labour-name {
            font-size: 8px;
        }

        .designation {
            margin-top: 1px;
            font-size: 6.5px;
            color: #64748b;
        }

        .status {
            display: inline-block;
            min-width: 13px;
            padding: 1px 2px;
            border-radius: 2px;
            font-size: 7px;
            font-weight: 700;
            text-align: center;
        }

        .p {
            border: 1px solid #86efac;
            background: #dcfce7;
            color: #15803d;
        }

        .a {
            border: 1px solid #fca5a5;
            background: #fee2e2;
            color: #b91c1c;
        }

        .hd {
            border: 1px solid #fcd34d;
            background: #fef3c7;
            color: #b45309;
        }

        .l {
            border: 1px solid #93c5fd;
            background: #dbeafe;
            color: #1d4ed8;
        }

        .wo {
            border: 1px solid #d1d5db;
            background: #f3f4f6;
            color: #4b5563;
        }

        .h {
            border: 1px solid #c4b5fd;
            background: #ede9fe;
            color: #6d28d9;
        }

        .present-total {
            background: #f0fdf4;
            color: #15803d;
            font-weight: 700;
        }

        .absent-total {
            background: #fef2f2;
            color: #b91c1c;
            font-weight: 700;
        }

        .half-total {
            background: #fffbeb;
            color: #b45309;
            font-weight: 700;
        }

        .leave-total {
            background: #eff6ff;
            color: #1d4ed8;
            font-weight: 700;
        }

        .ot-total {
            background: #f5f3ff;
            color: #6d28d9;
            font-weight: 700;
        }

        .no-data {
            margin-top: 10px;
            padding: 12px;
            border: 1px solid #cbd5e1;
            text-align: center;
            color: #64748b;
        }
    </style>
</head>

<body class="dense">

    <div class="footer">Generated from Ravion ERP on {{ now()->format('d M Y, h:i A') }}<span class="page"></span></div>

    @include('pdf.header', ['title' => 'Labour Attendance Register', 'number' => $periodLabel])

    <table class="details">
        <tr>
            <td class="label">Register type</td>
            <td>{{ ($filters['period_type'] ?? 'monthly') === 'weekly' ? 'Weekly' : 'Monthly' }}</td>
            <td class="label">Period</td>
            <td>{{ $periodStart->format('d M Y') }} - {{ $periodEnd->format('d M Y') }}</td>
            <td class="label">Workflow</td>
            <td>{{ ($filters['approved_only'] ?? true) ? 'Approved attendance only' : 'All active attendance' }}</td>
        </tr>
    </table>

    <table class="tally">
        <tr>
            <td><div class="label">Total labour</div><div class="value">{{ $summary['total_labour'] }}</div></td>
            <td><div class="label">Present</div><div class="value">{{ $summary['present'] }}</div></td>
            <td><div class="label">Absent</div><div class="value">{{ $summary['absent'] }}</div></td>
            <td><div class="label">Half day</div><div class="value">{{ $summary['half_day'] }}</div></td>
            <td><div class="label">Leave</div><div class="value">{{ $summary['leave'] }}</div></td>
            <td><div class="label">Normal hours</div><div class="value">{{ number_format((float) $summary['normal_hours'], 2) }}</div></td>
            <td><div class="label">OT hours</div><div class="value">{{ number_format((float) $summary['ot_hours'], 2) }}</div></td>
        </tr>
    </table>

    @forelse($projectGroups as $projectGroup)

        {{-- A short project moves to the next page whole, so its heading is never left behind. --}}
        <div @if (($projectGroup['summary']['total_labour'] ?? 99) <= 15) style="page-break-inside: avoid" @endif>

            <h2>
                {{ $projectGroup['project_name'] }}@if($projectGroup['project_code']) ({{ $projectGroup['project_code'] }})@endif
                <span class="note">
                    Labour {{ $projectGroup['summary']['total_labour'] }},
                    present {{ $projectGroup['summary']['present'] }},
                    absent {{ $projectGroup['summary']['absent'] }},
                    normal hours {{ number_format((float) $projectGroup['summary']['normal_hours'], 2) }},
                    OT hours {{ number_format((float) $projectGroup['summary']['ot_hours'], 2) }}
                </span>
            </h2>

            <table class="sheet register">
                <thead>
                    <tr>
                        <th class="labour-column">
                            Labour / Designation
                        </th>

                        @foreach($dateColumns as $dateColumn)
                            <th class="day-column {{ $dateColumn['is_sunday'] ? 'sunday' : '' }}">
                                <span class="day-number">
                                    {{ $dateColumn['day_number'] }}
                                </span>

                                <span class="weekday">
                                    {{ $dateColumn['weekday_short'] }}
                                </span>
                            </th>
                        @endforeach

                        <th class="summary-column">
                            P
                        </th>

                        <th class="summary-column">
                            A
                        </th>

                        <th class="summary-column">
                            HD
                        </th>

                        <th class="summary-column">
                            L
                        </th>

                        <th class="hours-column">
                            Normal
                        </th>

                        <th class="hours-column">
                            OT
                        </th>
                    </tr>
                </thead>

                <tbody>
                    @php $serial = 1; @endphp

                    @foreach($projectGroup['labour_groups'] as $labourGroup)
                        <tr class="group">
                            <td colspan="{{ $dateColumns->count() + 7 }}">
                                {{ $labourGroup['name'] }}
                            </td>
                        </tr>

                        @foreach($labourGroup['rows'] as $row)
                            <tr>
                                <td class="labour-column">
                                    <div class="labour-name">
                                        {{ $serial++ }}. {{ $row['labour_name'] }}
                                    </div>

                                    <div class="designation">
                                        {{ $row['designation'] }}
                                    </div>
                                </td>

                                @foreach($dateColumns as $dateColumn)
                                    @php
                                        $dayEntry = $row['days'][$dateColumn['key']] ?? null;
                                        $code = $dayEntry['code'] ?? null;

                                        $statusClass = match($code) {
                                            'P' => 'p',
                                            'A' => 'a',
                                            'HD' => 'hd',
                                            'L' => 'l',
                                            'WO' => 'wo',
                                            'H' => 'h',
                                            default => '',
                                        };
                                    @endphp

                                    <td class="day-column">
                                        @if($dayEntry)
                                            <span class="status {{ $statusClass }}">{{ $code }}</span>
                                        @else
                                            -
                                        @endif
                                    </td>
                                @endforeach

                                <td class="summary-column present-total">{{ $row['totals']['present'] }}</td>
                                <td class="summary-column absent-total">{{ $row['totals']['absent'] }}</td>
                                <td class="summary-column half-total">{{ $row['totals']['half_day'] }}</td>
                                <td class="summary-column leave-total">{{ $row['totals']['leave'] }}</td>
                                <td class="hours-column">{{ number_format((float) $row['totals']['normal_hours'], 2) }}</td>
                                <td class="hours-column ot-total">{{ number_format((float) $row['totals']['ot_hours'], 2) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>

        </div>

    @empty

        <div class="no-data">
            No labour attendance records were found for
            {{ $periodLabel }}.
        </div>

    @endforelse

    <div class="note">
        <strong>Codes:</strong>
        P = Present,
        A = Absent,
        HD = Half Day,
        L = Leave,
        WO = Weekly Off,
        H = Holiday.
        Sunday is highlighted, but actual Sunday attendance is shown.
    </div>

</body>
</html>
