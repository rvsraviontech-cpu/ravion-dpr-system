<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Labour Wage Report</title>
<style>
        @include('pdf.sheet-styles')
    </style>
</head>
<body class="dense">
@php
$scopeLabel=[
'all_projects'=>'All Projects',
'specific_project'=>'Specific Project',
'all_engineers'=>'All Engineers',
'specific_engineer'=>'Specific Engineer',
][$filters['scope']]??'Labour Wage Report';
$statusLabel=$filters['status']==='all_eligible'?'All Eligible':ucfirst($filters['status']);
$money=fn($v)=>number_format((float)$v,2);
$qty=function($v){return rtrim(rtrim(number_format((float)$v,2,'.',''),'0'),'.');};
@endphp

@include('pdf.header', ['title' => 'Labour Wage Report', 'number' => $scopeLabel.' | '.$periodLabel])

<table class="details">
<tr>
<td class="label">Report Period</td>
        <td>{{ $fromDate->format('d M Y') }} - {{ $toDate->format('d M Y') }}</td>
<td class="label">Period Type</td>
        <td>{{ $periodLabel }}</td>
<td class="label">Wage Sheet Status</td>
        <td>{{ $statusLabel }}</td>
<td class="label">Generated At</td>
        <td>{{ now()->format('d M Y, h:i A') }}</td>
</tr>
</table>

<table class="tally">
<tr>
<td><div class="label">Wage Sheets</div><div class="value">{{ $totals['wage_sheet_count'] }}</div></td>
<td><div class="label">Projects</div><div class="value">{{ $totals['project_count'] }}</div></td>
<td><div class="label">Unique Labour</div><div class="value">{{ $totals['labour_count'] }}</div></td>
<td><div class="label">Payable Days</div><div class="value">{{ $qty($totals['payable_days']) }}</div></td>
<td><div class="label">Normal Wages</div><div class="value">{{ $money($totals['normal_wages']) }}</div></td>
<td><div class="label">OT Amount</div><div class="value">{{ $money($totals['ot_amount']) }}</div></td>
<td><div class="label">Deductions</div><div class="value">{{ $money($totals['deductions']) }}</div></td>
<td><div class="label">Net Payable</div><div class="value">{{ $money($totals['net_payable']) }}</div></td>
</tr>
</table>
@if(in_array($filters['scope'],['all_engineers','specific_engineer'],true))
@foreach($engineerGroups as $group)

<table class="sheet">
<tbody>
<tr class="group">
<td colspan="10">
{{ $group['label'] }} ·
{{ $group['project_count'] }} project(s) ·
{{ $group['labour_count'] }} unique labour ·
{{ $qty($group['payable_days']) }} payable days ·
Net {{ $money($group['net_payable']) }}
</td>
</tr>
</tbody>
<thead>
<tr>
<th style="width:20%">Project</th>
<th class="num" style="width:7%">Weeks</th>
<th class="num" style="width:7%">Labour</th>
<th class="num" style="width:9%">Payable Days</th>
<th class="num" style="width:12%">Normal Wages</th>
<th class="num" style="width:8%">OT Hrs</th>
<th class="num" style="width:10%">OT Amount</th>
<th class="num" style="width:9%">Additions</th>
<th class="num" style="width:9%">Deductions</th>
<th class="num" style="width:12%">Net Payable</th>
</tr>
</thead>
<tbody>
@foreach($group['projects'] as $row)
<tr>
<td><strong>{{ $row['project_name'] }}</strong>@if($row['project_code'])<br><span class="sub">{{ $row['project_code'] }}</span>@endif</td>
<td class="num">{{ $row['wage_sheet_count'] }}</td>
<td class="num">{{ $row['labour_count'] }}</td>
<td class="num">{{ $qty($row['payable_days']) }}</td>
<td class="num">{{ $money($row['normal_wages']) }}</td>
<td class="num">{{ $qty($row['ot_hours']) }}</td>
<td class="num">{{ $money($row['ot_amount']) }}</td>
<td class="num">{{ $money($row['additions']) }}</td>
<td class="num">{{ $money($row['deductions']) }}</td>
<td class="num"><strong>{{ $money($row['net_payable']) }}</strong></td>
</tr>
@endforeach
<tr class="total">
<td>Engineer Total</td>
<td class="num">{{ $group['project_count'] }}</td>
<td class="num">{{ $group['labour_count'] }}</td>
<td class="num">{{ $qty($group['payable_days']) }}</td>
<td class="num">{{ $money($group['normal_wages']) }}</td>
<td></td>
<td class="num">{{ $money($group['ot_amount']) }}</td>
<td></td>
<td></td>
<td class="num">{{ $money($group['net_payable']) }}</td>
</tr>
</tbody>
</table>
@endforeach
@else
<table class="sheet">
<thead>
<tr>
<th style="width:18%">Project</th>
<th style="width:14%">Engineer(s)</th>
<th class="num" style="width:6%">Weeks</th>
<th class="num" style="width:6%">Labour</th>
<th class="num" style="width:9%">Payable Days</th>
<th class="num" style="width:11%">Normal Wages</th>
<th class="num" style="width:7%">OT Hrs</th>
<th class="num" style="width:9%">OT Amount</th>
<th class="num" style="width:8%">Additions</th>
<th class="num" style="width:8%">Deductions</th>
<th class="num" style="width:10%">Net Payable</th>
</tr>
</thead>
<tbody>
@foreach($projectRows as $row)
<tr>
<td><strong>{{ $row['project_name'] }}</strong>@if($row['project_code'])<br><span class="sub">{{ $row['project_code'] }}</span>@endif</td>
<td>{{ $row['engineer_names'] ?: 'Unassigned' }}</td>
<td class="num">{{ $row['wage_sheet_count'] }}</td>
<td class="num">{{ $row['labour_count'] }}</td>
<td class="num">{{ $qty($row['payable_days']) }}</td>
<td class="num">{{ $money($row['normal_wages']) }}</td>
<td class="num">{{ $qty($row['ot_hours']) }}</td>
<td class="num">{{ $money($row['ot_amount']) }}</td>
<td class="num">{{ $money($row['additions']) }}</td>
<td class="num">{{ $money($row['deductions']) }}</td>
<td class="num"><strong>{{ $money($row['net_payable']) }}</strong></td>
</tr>
@endforeach
<tr class="total">
<td colspan="2">Grand Total</td>
<td class="num">{{ $totals['wage_sheet_count'] }}</td>
<td class="num">{{ $totals['labour_count'] }}</td>
<td class="num">{{ $qty($totals['payable_days']) }}</td>
<td class="num">{{ $money($totals['normal_wages']) }}</td>
<td class="num">{{ $qty($totals['ot_hours']) }}</td>
<td class="num">{{ $money($totals['ot_amount']) }}</td>
<td class="num">{{ $money($totals['additions']) }}</td>
<td class="num">{{ $money($totals['deductions']) }}</td>
<td class="num">{{ $money($totals['net_payable']) }}</td>
</tr>
</tbody>
</table>
@endif

<div class="footer">Ravion ERP · Labour Wage Report · {{ $fromDate->format('d M Y') }} - {{ $toDate->format('d M Y') }} · All amounts in rupees<span class="page"></span></div>
</body>
</html>
