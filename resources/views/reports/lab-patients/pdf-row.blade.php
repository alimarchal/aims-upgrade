<tr @if($row['number'] % 2 === 0) class="z" @endif>
    <td width="3%" class="c">{{ $row['number'] }}</td>
    <td width="7.5%"><b>{{ $row['mr_no'] }}</b><br><span class="m">{{ $row['registered_on'] }}</span></td>
    <td width="12%"><b>{{ $row['name'] }}</b>@if($row['father_husband'] !== '')<br><span class="m">{{ $row['father_husband'] }}</span>@endif</td>
    <td width="8%">{{ $row['age_sex'] }}<br><span class="m">{{ $row['dob'] }}@if($row['blood_group'] !== '') · {{ $row['blood_group'] }}@endif</span></td>
    <td width="9%"><span style="white-space:nowrap">{{ $row['mobile'] }}</span>@if($row['phone'] !== '')<br>{{ $row['phone'] }}@endif @if($row['email'] !== '')<br>{{ $row['email'] }}@endif</td>
    <td width="8%">{{ $row['cnic'] }}</td>
    <td width="8%">{{ $row['address'] }}</td>
    <td width="16.5%">{{ $row['tests'] }}</td>
    <td width="11%">{{ $row['invoice_ids'] }}<br><span class="m">{{ $row['visit_times'] }}</span></td>
    <td width="8.5%">{{ $row['registered_by'] }}</td>
    <td width="8.5%">{{ $row['issued_by'] }}</td>
</tr>
