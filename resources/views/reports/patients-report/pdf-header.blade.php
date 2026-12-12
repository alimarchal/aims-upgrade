<table width="100%" style="border:none;">
    <tr>
        <td width="20%" style="border:none;">
            @if($logo)
                <img src="{{ $logo }}" height="38">
            @endif
        </td>
        <td width="60%" style="border:none;text-align:center;">
            <div style="font-size:14pt;font-weight:bold;">Abbas Institute of Medical Sciences, Muzaffarabad</div>
            <div style="font-size:11pt;font-weight:bold;">Patients Report</div>
            <div style="font-size:9pt;">{{ $period }} &nbsp;|&nbsp; Total Patients: {{ number_format($total) }}</div>
        </td>
        <td width="20%" style="border:none;text-align:right;font-size:8pt;">Generated: {{ now()->format('d-M-Y h:i A') }}</td>
    </tr>
</table>
@if($appliedFilters !== [])
    <div class="f" style="text-align:center;"><b>Filters:</b> {{ implode(' | ', $appliedFilters) }}</div>
@endif
@if($withColumns)
    <table class="t" style="margin-top:4px;">
        <tr>
            <th class="c" width="3%">#</th>
            <th width="7%">MR No<br>Reg. Date</th>
            <th width="11%">Patient Name<br>Father / Husband</th>
            <th width="7.5%">Age / Sex<br>DOB · Blood</th>
            <th width="8.5%">Mobile<br>Phone · Email</th>
            <th width="7.5%">CNIC</th>
            <th width="7.5%">Address</th>
            <th width="14%">Tests</th>
            <th width="9%">Chits<br>(Department)</th>
            <th width="10.5%">Invoice / Chit No(s)<br>Visit Date &amp; Time</th>
            <th width="7%">Registered By</th>
            <th width="7.5%">Issued By</th>
        </tr>
    </table>
@endif
