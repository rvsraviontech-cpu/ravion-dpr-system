{{-- The Work Done of one labourer in the attendance table, for the screen and the PDF. --}}
@forelse($workByLabour->get($detail->labour_id, []) as $work)
    <div>{{ $work }}</div>
@empty
    {{ $detail->attendanceStatus?->counts_as_present ? 'No work in this DPR' : '-' }}
@endforelse
