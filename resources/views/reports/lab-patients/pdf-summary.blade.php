@if($appliedFilters !== [])
    <div class="f"><b>Filters:</b> {{ implode(' | ', $appliedFilters) }}</div>
@endif
<table class="s">
    <thead>
    <tr>
        <th>Category</th>
        <th class="n">Patients</th>
        <th class="n">Tests</th>
    </tr>
    </thead>
    <tbody>
    @foreach($summary['categories'] as $category)
        <tr>
            <td>{{ $category['name'] }}</td>
            <td class="n">{{ number_format($category['patients']) }}</td>
            <td class="n">{{ number_format($category['tests']) }}</td>
        </tr>
    @endforeach
    <tr>
        <td><b>Total (unique patients)</b></td>
        <td class="n"><b>{{ number_format($summary['patients']) }}</b></td>
        <td class="n"><b>{{ number_format($summary['tests']) }}</b></td>
    </tr>
    </tbody>
</table>
<div class="f">Invoices: {{ number_format($summary['invoices']) }}. A patient tested in more than one category is counted once in the total.</div>
