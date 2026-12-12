@section('custom_header')
    <style>
        @media print {
            @page { size: landscape; margin: 8mm; }
            .report-table th, .report-table td { font-size: 9px !important; padding: 2px !important; }
        }
    </style>
@endsection
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Patients Report
            <div class="flex justify-center items-center float-right print:hidden">
                <button onclick="window.print()" class="flex items-center px-4 py-2 text-gray-600 bg-white border rounded-lg focus:outline-none hover:bg-gray-100 transition-colors duration-200 ml-2" title="Print">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                    </svg>
                </button>

                @if($searched)
                    <a href="{{ route('reports.misc.patients-report', array_merge(request()->except(['page', 'download_token']), ['output' => 'pdf'])) }}"
                       class="flex items-center px-4 py-2 text-gray-600 bg-white border rounded-lg hover:bg-gray-100 transition-colors duration-200 ml-2" title="Download PDF">
                        <span style="font-size: 14px;">Download PDF</span>
                    </a>
                @endif

                <a href="javascript:;" id="toggle"
                   class="flex items-center px-4 py-2 text-gray-600 bg-white border rounded-lg focus:outline-none hover:bg-gray-100 transition-colors duration-200 ml-2" title="Search Filters">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                    </svg>
                    <span class="hidden md:inline-block ml-2" style="font-size: 14px;">Search Filters</span>
                </a>
            </div>
        </h2>
    </x-slot>

    <div class="max-w-7xl mx-auto mt-12 px-4 sm:px-6 lg:px-8 print:hidden" style="display: none" id="filters">
        <div class="rounded-xl p-4 bg-white shadow-lg">
            <form action="{{ route('reports.misc.patients-report') }}" method="GET" id="report-form">
                <input type="hidden" name="download_token" id="download_token" value="">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <x-label for="period" value="Period" :required="false"/>
                        <select name="period" id="period" class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500">
                            @foreach(['custom' => 'Custom range', 'today' => 'Today', 'yesterday' => 'Yesterday', 'current_week' => 'This week', 'current_month' => 'This month', 'last_month' => 'Last month', 'current_year' => 'This year'] as $value => $label)
                                <option value="{{ $value }}" @selected(request('period', 'custom') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="start_date" class="block text-gray-700 font-bold mb-2">Start Date</label>
                        <input type="date" name="start_date" value="{{ request('start_date') }}" required id="start_date" class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500">
                    </div>

                    <div>
                        <label for="end_date" class="block text-gray-700 font-bold mb-2">End Date</label>
                        <input type="date" name="end_date" value="{{ request('end_date') }}" required id="end_date" class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500">
                    </div>

                    <div>
                        <x-label for="output" value="Output" :required="false"/>
                        <select name="output" id="output" class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500">
                            <option value="screen" @selected(request('output', 'screen') === 'screen')>Show on screen</option>
                            <option value="pdf" @selected(request('output') === 'pdf')>Download PDF</option>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <x-label for="category_ids" value="Category" :required="false"/>
                        <select name="category_ids[]" id="category_ids" multiple class="select2 w-full" style="width: 100%" data-placeholder="All categories">
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected(in_array((string) $category->id, (array) request('category_ids', []), true))>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <x-label for="test_ids" value="Test / Chit" :required="false"/>
                        <select name="test_ids[]" id="test_ids" multiple class="select2 w-full" style="width: 100%" data-placeholder="All tests and chits">
                            @foreach($categories as $category)
                                <optgroup label="{{ $category->name }}">
                                    @foreach($tests->where('fee_category_id', $category->id) as $test)
                                        <option value="{{ $test->id }}" @selected(in_array((string) $test->id, (array) request('test_ids', []), true))>{{ $test->type }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <x-label for="search" value="MR No / Name / Mobile / CNIC" :required="false"/>
                        <input type="text" name="search" value="{{ request('search') }}" id="search" maxlength="100" class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500">
                    </div>

                    <div>
                        <x-label for="address" value="Address" :required="false"/>
                        <input type="text" name="address" value="{{ request('address') }}" id="address" maxlength="100" class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500">
                    </div>

                    <div>
                        <x-label for="sex" value="Sex" :required="false"/>
                        <select name="sex" id="sex" class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500">
                            <option value="">All</option>
                            <option value="1" @selected(request('sex') === '1')>Male</option>
                            <option value="0" @selected(request('sex') === '0')>Female</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <x-label for="age_from" value="Age from" :required="false"/>
                            <input type="number" min="0" max="150" name="age_from" value="{{ request('age_from') }}" id="age_from" class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500">
                        </div>
                        <div>
                            <x-label for="age_to" value="Age to" :required="false"/>
                            <input type="number" min="0" max="150" name="age_to" value="{{ request('age_to') }}" id="age_to" class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500">
                        </div>
                    </div>

                    <div>
                        <x-label for="issued_by" value="Invoice Issued By" :required="false"/>
                        <select name="issued_by" id="issued_by" class="select2 w-full" style="width: 100%">
                            <option value="">All users</option>
                            @foreach($users as $user)
                                <option value="{{ $user->id }}" @selected(request('issued_by') === (string) $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <x-label for="registered_by" value="Patient Registered By" :required="false"/>
                        <select name="registered_by" id="registered_by" class="select2 w-full" style="width: 100%">
                            <option value="">All users</option>
                            @foreach($users as $user)
                                <option value="{{ $user->id }}" @selected(request('registered_by') === (string) $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-end">
                        <label for="show_summary" class="inline-flex items-center gap-2 py-2 text-gray-700">
                            <input type="checkbox" name="show_summary" id="show_summary" value="1" @checked(request()->boolean('show_summary')) class="rounded border-gray-300">
                            Show category summary
                        </label>
                    </div>

                    <div class="flex items-end gap-2">
                        <button id="search-button" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline disabled:opacity-50 disabled:cursor-not-allowed" type="submit">
                            Search
                        </button>
                        <a href="{{ route('reports.misc.patients-report') }}" class="py-2 px-4 rounded border text-gray-700 hover:bg-gray-100">Reset</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div id="progress-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50" role="alertdialog" aria-modal="true" aria-live="polite">
        <div class="w-80 rounded-lg bg-white p-6 text-center shadow-xl">
            <p id="progress-title" class="font-semibold text-gray-800">Generating report...</p>
            <p class="mt-1 text-sm text-gray-500">Please wait, do not close or refresh this page.</p>
            <div class="mt-4 h-2 w-full overflow-hidden rounded bg-gray-200">
                <div class="h-2 w-1/3 rounded bg-blue-500" style="animation: progress-slide 1.2s ease-in-out infinite;"></div>
            </div>
        </div>
    </div>
    <style>
        @keyframes progress-slide { 0% { transform: translateX(-100%); } 100% { transform: translateX(300%); } }
    </style>

    <div class="py-12">
        <div class="max-w-8xl mx-auto sm:px-6 lg:px-8">
            <x-validation-errors class="mb-4"/>
            <div class="bg-white p-4">
                <div class="grid grid-cols-3 gap-4">
                    <div></div>
                    <div class="flex items-center justify-center">
                        <img src="{{ \Illuminate\Support\Facades\Storage::url('Aimsa8 copy 2.png') }}" alt="Logo" style="width: 300px;">
                    </div>
                    <div></div>
                </div>

                @unless($searched)
                    <p class="text-center text-gray-500 py-12">Click Search Filters, choose a date range and press Search.</p>
                @else
                    <p class="text-center font-extrabold mb-4">
                        Patients Report: {{ $period }}
                        <br>
                        <span>Software Developed By SeeChange Innovative - Contact No: 0335-9991441</span>
                    </p>

                    @if($appliedFilters !== [])
                        <p class="text-center text-sm text-gray-700 mb-4"><span class="font-bold">Filters:</span> {{ implode(' | ', $appliedFilters) }}</p>
                    @endif

                    @if($summary !== null)
                        <div class="flex justify-center mb-2">
                            <table class="text-sm border-collapse border border-black" id="category-summary">
                                <thead>
                                <tr class="bg-gray-100">
                                    <th class="border border-black px-4 py-1 text-left">Category</th>
                                    <th class="border border-black px-4 py-1 text-right">Patients</th>
                                    <th class="border border-black px-4 py-1 text-right">Tests / Chits</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($summary['categories'] as $category)
                                    <tr>
                                        <td class="border border-black px-4 py-1">{{ $category['name'] }}</td>
                                        <td class="border border-black px-4 py-1 text-right">{{ number_format($category['patients']) }}</td>
                                        <td class="border border-black px-4 py-1 text-right">{{ number_format($category['items']) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="font-bold">
                                    <td class="border border-black px-4 py-1">Total (unique patients)</td>
                                    <td class="border border-black px-4 py-1 text-right">{{ number_format($summary['patients']) }}</td>
                                    <td class="border border-black px-4 py-1 text-right">{{ number_format($summary['tests'] + $summary['chits']) }}</td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="text-center text-xs text-gray-500 mb-4">
                            Tests: {{ number_format($summary['tests']) }} on {{ number_format($summary['invoices']) }} invoices. Chits: {{ number_format($summary['chits']) }}. A patient seen in more than one category is counted once in the total.
                        </p>
                    @endif
                    <p class="text-center text-xs text-gray-500 mb-4">
                        Showing {{ number_format($patients->firstItem() ?? 0) }}–{{ number_format($patients->lastItem() ?? 0) }} of {{ number_format($patients->total()) }} patients; Download PDF for all of them.
                    </p>

                    <div class="overflow-x-auto">
                        <table class="report-table min-w-full border-collapse border border-black text-xs" style="min-width: 1200px">
                            <thead>
                            <tr class="bg-gray-800 text-white">
                                <th class="border border-black px-2 py-2">#</th>
                                <th class="border border-black px-2 py-2 text-left">MR No<br>Reg. Date</th>
                                <th class="border border-black px-2 py-2 text-left">Patient Name<br>Father / Husband</th>
                                <th class="border border-black px-2 py-2 text-left">Age / Sex<br>DOB · Blood</th>
                                <th class="border border-black px-2 py-2 text-left">Mobile<br>Phone · Email</th>
                                <th class="border border-black px-2 py-2 text-left">CNIC</th>
                                <th class="border border-black px-2 py-2 text-left">Address</th>
                                <th class="border border-black px-2 py-2 text-left">Tests</th>
                                <th class="border border-black px-2 py-2 text-left">Chits (Department)</th>
                                <th class="border border-black px-2 py-2 text-left">Invoice / Chit No(s)<br>Visit Date &amp; Time</th>
                                <th class="border border-black px-2 py-2 text-left">Registered By</th>
                                <th class="border border-black px-2 py-2 text-left">Issued By</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($rows as $row)
                                <tr @class(['align-top', 'bg-gray-50' => $row['number'] % 2 === 0])>
                                    <td class="border border-black px-2 py-1 text-center">{{ $row['number'] }}</td>
                                    <td class="border border-black px-2 py-1"><span class="font-bold">{{ $row['mr_no'] }}</span><br><span class="text-gray-600">{{ $row['registered_on'] }}</span></td>
                                    <td class="border border-black px-2 py-1"><span class="font-bold">{{ $row['name'] }}</span>@if($row['father_husband'] !== '')<br><span class="text-gray-600">{{ $row['father_husband'] }}</span>@endif</td>
                                    <td class="border border-black px-2 py-1 whitespace-nowrap">{{ $row['age_sex'] }}<br><span class="text-gray-600">{{ $row['dob'] }}@if($row['blood_group'] !== '') · {{ $row['blood_group'] }}@endif</span></td>
                                    <td class="border border-black px-2 py-1"><span class="whitespace-nowrap">{{ $row['mobile'] }}</span>@if($row['phone'] !== '')<br>{{ $row['phone'] }}@endif @if($row['email'] !== '')<br>{{ $row['email'] }}@endif</td>
                                    <td class="border border-black px-2 py-1">{{ $row['cnic'] }}</td>
                                    <td class="border border-black px-2 py-1">{{ $row['address'] }}</td>
                                    <td class="border border-black px-2 py-1">{{ $row['tests'] }}</td>
                                    <td class="border border-black px-2 py-1">{{ $row['chits'] }}</td>
                                    <td class="border border-black px-2 py-1">@if($row['invoice_ids'] !== '')Inv: {{ $row['invoice_ids'] }}<br>@endif @if($row['chit_ids'] !== '')Chit: {{ $row['chit_ids'] }}<br>@endif<span class="text-gray-600">{{ $row['visit_times'] }}</span></td>
                                    <td class="border border-black px-2 py-1">{{ $row['registered_by'] }}</td>
                                    <td class="border border-black px-2 py-1">{{ $row['issued_by'] }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="12" class="border border-black px-2 py-6 text-center text-gray-500">No patients match these filters.</td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4 print:hidden">
                        {{ $patients->links() }}
                    </div>
                @endunless
            </div>
        </div>
    </div>

    @section('custom_script')
        <script>
            const targetDiv = document.getElementById('filters');
            document.getElementById('toggle').onclick = function () {
                targetDiv.style.display = targetDiv.style.display !== 'none' ? 'none' : 'block';
            };

            $(function () {
                $('.select2').each(function () {
                    $(this).select2({ placeholder: $(this).data('placeholder') || '', allowClear: true, width: '100%' });
                });
            });

            const periodSelect = document.getElementById('period');
            const pad = (n) => String(n).padStart(2, '0');
            const fmt = (d) => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());

            function periodRange(period) {
                const now = new Date();
                const y = now.getFullYear();
                const m = now.getMonth();
                const d = now.getDate();
                const weekStart = new Date(y, m, d - ((now.getDay() + 6) % 7));
                const ranges = {
                    today: [now, now],
                    yesterday: [new Date(y, m, d - 1), new Date(y, m, d - 1)],
                    current_week: [weekStart, now],
                    current_month: [new Date(y, m, 1), new Date(y, m + 1, 0)],
                    last_month: [new Date(y, m - 1, 1), new Date(y, m, 0)],
                    current_year: [new Date(y, 0, 1), new Date(y, 11, 31)],
                };
                return ranges[period] ?? null;
            }

            periodSelect.addEventListener('change', function () {
                const range = periodRange(this.value);
                if (range) {
                    document.getElementById('start_date').value = fmt(range[0]);
                    document.getElementById('end_date').value = fmt(range[1]);
                }
            });

            ['start_date', 'end_date'].forEach((id) => {
                document.getElementById(id).addEventListener('change', () => { periodSelect.value = 'custom'; });
            });

            const reportForm = document.getElementById('report-form');
            const progressModal = document.getElementById('progress-modal');
            const searchButton = document.getElementById('search-button');

            function setBusy(busy, title) {
                progressModal.classList.toggle('hidden', !busy);
                progressModal.classList.toggle('flex', busy);
                searchButton.disabled = busy;
                if (title) {
                    document.getElementById('progress-title').textContent = title;
                }
            }

            reportForm.addEventListener('submit', function () {
                const output = document.getElementById('output').value;
                const token = Date.now() + '' + Math.floor(Math.random() * 1000);
                document.getElementById('download_token').value = token;
                setBusy(true, output === 'pdf' ? 'Generating PDF...' : 'Loading report...');

                if (output !== 'pdf') {
                    return;
                }

                const startedAt = Date.now();
                const downloadTimer = setInterval(function () {
                    if (document.cookie.split('; ').includes('report_download=' + token) || Date.now() - startedAt > 600000) {
                        clearInterval(downloadTimer);
                        document.cookie = 'report_download=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
                        setBusy(false);
                    }
                }, 500);
            });

            window.addEventListener('pageshow', function () {
                setBusy(false);
            });
        </script>
    @endsection
</x-app-layout>
