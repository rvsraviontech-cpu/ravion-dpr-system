{{-- Letterhead shared by PDF documents. Needs $title; $number and $note are optional lines under it. --}}
@php $logoPath = public_path('images/ravion-po-logo.png'); @endphp
<table class="doc-head">
    <tr>
        <td style="width:50%">
            @if(is_file($logoPath))
                <img class="doc-logo" src="data:image/png;base64,{{ base64_encode(file_get_contents($logoPath)) }}" alt="Ravion">
            @endif
            <div class="doc-company">RAVION VERTEX SYSTEMS PVT LTD</div>
        </td>
        <td style="width:50%">
            <div class="doc-title">{{ $title }}</div>
            @isset($number)<div class="doc-number">{{ $number }}</div>@endisset
            @isset($note)<div class="doc-number">{{ $note }}</div>@endisset
        </td>
    </tr>
</table>
<div class="doc-rule"></div>
