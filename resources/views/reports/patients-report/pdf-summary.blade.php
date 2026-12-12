<table class="s">
    <thead>
    <tr>
        <th>Category</th>
        <th class="n">Patients</th>
        <th class="n">Tests / Chits</th>
    </tr>
    </thead>
    <tbody>
    @foreach($summary['categories'] as $category)
        <tr>
            <td>{{ $category['name'] }}</td>
            <td class="n">{{ number_format($category['patients']) }}</td>
            <td class="n">{{ number_format($category['items']) }}</td>
        </tr>
    @endforeach
    <tr>
        <td><b>Total (unique patients)</b></td>
        <td class="n"><b>{{ number_format($summary['patients']) }}</b></td>
        <td class="n"><b>{{ number_format($summary['tests'] + $summary['chits']) }}</b></td>
    </tr>
    </tbody>
</table>
<div class="f">Tests: {{ number_format($summary['tests']) }} on {{ number_format($summary['invoices']) }} invoices. Chits: {{ number_format($summary['chits']) }}. A patient seen in more than one category is counted once in the total.</div>
