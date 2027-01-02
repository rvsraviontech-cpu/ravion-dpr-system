{{-- Who was paid. A vendor or contractor of the ERP, or just the name from Odoo. --}}
@if($several)<option value="each">As known for each name</option>@endif
<option value="name">Only the name from Odoo</option>
<optgroup label="Vendors">@foreach($vendors as $id => $name)<option value="vendor-{{ $id }}" @selected($chosen === 'vendor-'.$id)>{{ $name }}</option>@endforeach</optgroup>
<optgroup label="Contractors">@foreach($contractors as $id => $name)<option value="contractor-{{ $id }}" @selected($chosen === 'contractor-'.$id)>{{ $name }}</option>@endforeach</optgroup>
