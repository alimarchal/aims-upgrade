<?php

namespace App\Http\Controllers;

use App\Http\Requests\PatientsReportRequest;
use App\Models\FeeCategory;
use App\Models\FeeType;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Mpdf\Config\FontVariables;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientsReportController extends Controller
{
    private const ROWS_PER_SCREEN_PAGE = 100;

    private const PDF_ROWS_PER_CHUNK = 200;

    private const PDF_MEMORY_LIMIT = '1024M';

    public function index(PatientsReportRequest $request): View|StreamedResponse
    {
        $options = $this->filterOptions();

        if (! $request->hasDateRange()) {
            return view('reports.patients-report.index', [...$options, 'searched' => false]);
        }

        [$startAt, $endAt] = $this->dateRange($request);
        $filters = $request->filters();

        if ($request->input('output') === 'pdf') {
            return $this->pdf($request, $startAt, $endAt, $filters, $options);
        }

        $patients = $this->patientsQuery($startAt, $endAt, $filters)
            ->paginate(self::ROWS_PER_SCREEN_PAGE)
            ->withQueryString();

        $rows = [];
        foreach ($patients->items() as $offset => $patient) {
            $rows[] = $this->present($patient, $patients->firstItem() + $offset);
        }

        return view('reports.patients-report.index', [
            ...$options,
            'searched' => true,
            'patients' => $patients,
            'rows' => $rows,
            'summary' => $request->wantsSummary() ? $this->summary($startAt, $endAt, $filters) : null,
            'appliedFilters' => $this->describeFilters($filters, $options),
            'period' => $this->describePeriod($startAt, $endAt),
        ]);
    }

    /**
     * Every billed test and every issued chit in the range that matches the filters, one row each.
     *
     * Columns: kind ('test' or 'chit'), patient_id, fee_type_id, item, fee_category_id, reference_id
     * (invoice id for a test, chit id for a chit), issued_by_id, visited_at, department (chits only).
     *
     * @param  array<string, mixed>  $filters
     */
    public function visitsQuery(Carbon $startAt, Carbon $endAt, array $filters): Builder
    {
        $tests = DB::table('patient_tests as pt')
            ->join('fee_types as ft', 'ft.id', '=', 'pt.fee_type_id')
            ->leftJoin('invoices as i', 'i.id', '=', 'pt.invoice_id')
            ->where('ft.status', 'Normal')
            ->where('pt.status', 'Normal')
            ->whereNull('pt.deleted_at')
            ->whereBetween('pt.created_at', [$startAt, $endAt])
            ->selectRaw("'test' AS kind, pt.patient_id, pt.fee_type_id, ft.type AS item, ft.fee_category_id, pt.invoice_id AS reference_id, i.user_id AS issued_by_id, pt.created_at AS visited_at, CAST(NULL AS varchar) AS department");

        $chits = DB::table('chits as c')
            ->join('fee_types as ft', 'ft.id', '=', 'c.fee_type_id')
            ->leftJoin('departments as d', 'd.id', '=', 'c.department_id')
            ->whereNull('c.deleted_at')
            ->whereBetween('c.issued_date', [$startAt, $endAt])
            ->selectRaw("'chit' AS kind, c.patient_id, c.fee_type_id, ft.type AS item, ft.fee_category_id, c.id AS reference_id, c.user_id AS issued_by_id, c.issued_date AS visited_at, d.name AS department");

        return DB::query()
            ->fromSub($tests->unionAll($chits), 'v')
            ->join('patients as p', 'p.id', '=', 'v.patient_id')
            ->whereNull('p.deleted_at')
            ->when($filters['category_ids'] ?? null, fn (Builder $query, array $ids) => $query->whereIn('v.fee_category_id', $ids))
            ->when($filters['test_ids'] ?? null, fn (Builder $query, array $ids) => $query->whereIn('v.fee_type_id', $ids))
            ->when(isset($filters['sex']), fn (Builder $query) => $query->where('p.sex', $filters['sex'] === '1'))
            ->when(isset($filters['age_from']), fn (Builder $query) => $query->whereRaw($this->ageInYearsSql().' >= ?', [$filters['age_from']]))
            ->when(isset($filters['age_to']), fn (Builder $query) => $query->whereRaw($this->ageInYearsSql().' <= ?', [$filters['age_to']]))
            ->when($filters['issued_by'] ?? null, fn (Builder $query, int $userId) => $query->where('v.issued_by_id', $userId))
            ->when($filters['registered_by'] ?? null, fn (Builder $query, int $userId) => $query->where('p.user_id', $userId))
            ->when($filters['address'] ?? null, fn (Builder $query, string $address) => $query->where('p.address', 'ILIKE', '%'.$address.'%'))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $like = '%'.$search.'%';
                $query->where(function (Builder $query) use ($search, $like): void {
                    if (ctype_digit($search)) {
                        $query->where('p.id', (int) $search);
                    }

                    $query->orWhereRaw("CONCAT_WS(' ', p.title, p.first_name, p.last_name) ILIKE ?", [$like])
                        ->orWhere('p.father_husband_name', 'ILIKE', $like)
                        ->orWhere('p.mobile', 'ILIKE', $like)
                        ->orWhere('p.phone', 'ILIKE', $like)
                        ->orWhere('p.cnic', 'ILIKE', $like);
                });
            });
    }

    /**
     * One row per patient with at least one matching test or chit in the range, earliest visit first.
     *
     * @param  array<string, mixed>  $filters
     */
    public function patientsQuery(Carbon $startAt, Carbon $endAt, array $filters): Builder
    {
        $chitLabel = "v.item || COALESCE(' (' || v.department || ')', '')";

        return $this->visitsQuery($startAt, $endAt, $filters)
            ->leftJoin('users as ru', 'ru.id', '=', 'p.user_id')
            ->leftJoin('users as iu', 'iu.id', '=', 'v.issued_by_id')
            ->groupBy('p.id')
            ->select([
                'p.id', 'p.title', 'p.first_name', 'p.last_name', 'p.relationship_title', 'p.father_husband_name',
                'p.age', 'p.years_months', 'p.dob', 'p.sex', 'p.blood_group', 'p.mobile', 'p.phone', 'p.email',
                'p.cnic', 'p.address', 'p.registration_date', 'p.created_at as registered_at',
            ])
            ->selectRaw('MAX(ru.name) AS registered_by')
            ->selectRaw("string_agg(DISTINCT v.item, ', ' ORDER BY v.item) FILTER (WHERE v.kind = 'test') AS tests")
            ->selectRaw("string_agg(DISTINCT {$chitLabel}, ', ' ORDER BY {$chitLabel}) FILTER (WHERE v.kind = 'chit') AS chits")
            ->selectRaw("string_agg(DISTINCT v.reference_id::text, ', ') FILTER (WHERE v.kind = 'test') AS invoice_ids")
            ->selectRaw("string_agg(DISTINCT v.reference_id::text, ', ') FILTER (WHERE v.kind = 'chit') AS chit_ids")
            ->selectRaw("string_agg(DISTINCT iu.name, ', ' ORDER BY iu.name) AS issued_by")
            ->selectRaw("string_agg(DISTINCT to_char(v.visited_at, 'YYYY-MM-DD HH24:MI'), ',') AS visit_times")
            ->orderByRaw('MIN(v.visited_at)')
            ->orderBy('p.id');
    }

    /**
     * Patients and tests/chits per fee category, plus overall totals, for the same filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array{categories: list<array{name: string, patients: int, items: int}>, patients: int, invoices: int, tests: int, chits: int}
     */
    public function summary(Carbon $startAt, Carbon $endAt, array $filters): array
    {
        $categories = $this->visitsQuery($startAt, $endAt, $filters)
            ->join('fee_categories as fc', 'fc.id', '=', 'v.fee_category_id')
            ->groupBy('fc.id', 'fc.name')
            ->orderBy('fc.name')
            ->select('fc.name')
            ->selectRaw('COUNT(DISTINCT v.patient_id) AS patients, COUNT(*) AS items')
            ->get()
            ->map(fn (object $category): array => [
                'name' => $category->name,
                'patients' => (int) $category->patients,
                'items' => (int) $category->items,
            ])
            ->all();

        $totals = $this->visitsQuery($startAt, $endAt, $filters)
            ->selectRaw("COUNT(DISTINCT v.patient_id) AS patients, COUNT(DISTINCT v.reference_id) FILTER (WHERE v.kind = 'test') AS invoices")
            ->selectRaw("COUNT(*) FILTER (WHERE v.kind = 'test') AS tests, COUNT(*) FILTER (WHERE v.kind = 'chit') AS chits")
            ->first();

        return [
            'categories' => $categories,
            'patients' => (int) $totals->patients,
            'invoices' => (int) $totals->invoices,
            'tests' => (int) $totals->tests,
            'chits' => (int) $totals->chits,
        ];
    }

    /**
     * Turn a patient row into the display values shared by the screen and the PDF.
     *
     * @return array{number: int, mr_no: string, registered_on: string, name: string, father_husband: string, age_sex: string, dob: string, blood_group: string, mobile: string, phone: string, email: string, cnic: string, address: string, tests: string, chits: string, invoice_ids: string, chit_ids: string, visit_times: string, registered_by: string, issued_by: string}
     */
    public function present(object $patient, int $number): array
    {
        $fatherHusbandName = $this->clean($patient->father_husband_name);
        $ageUnit = match ($patient->years_months) {
            'Year(s)' => 'Y',
            null, '' => '',
            default => mb_substr($patient->years_months, 0, 1),
        };

        $visitTimes = collect(explode(',', (string) $patient->visit_times))
            ->filter()
            ->map(fn (string $visit): string => Carbon::parse($visit)->format('d-M-y h:i A'))
            ->implode(', ');

        return [
            'number' => $number,
            'mr_no' => (string) $patient->id,
            'registered_on' => $this->date($patient->registration_date ?? $patient->registered_at),
            'name' => trim(implode(' ', array_filter([$patient->title, $patient->first_name, $patient->last_name]))),
            'father_husband' => $fatherHusbandName === '' ? '' : trim(($patient->relationship_title ? $patient->relationship_title.' ' : '').$fatherHusbandName),
            'age_sex' => trim($patient->age.' '.$ageUnit).' / '.($patient->sex ? 'M' : 'F'),
            'dob' => $this->date($patient->dob),
            'blood_group' => $patient->blood_group === 'Unknown' ? '' : $this->clean($patient->blood_group),
            'mobile' => trim((string) $patient->mobile),
            'phone' => $this->clean($patient->phone),
            'email' => trim((string) $patient->email),
            'cnic' => $this->clean(str_replace('-', '', (string) $patient->cnic)) === '' ? '' : trim((string) $patient->cnic),
            'address' => $this->clean($patient->address),
            'tests' => (string) $patient->tests,
            'chits' => (string) $patient->chits,
            'invoice_ids' => (string) $patient->invoice_ids,
            'chit_ids' => (string) $patient->chit_ids,
            'visit_times' => $visitTimes,
            'registered_by' => (string) $patient->registered_by,
            'issued_by' => (string) $patient->issued_by,
        ];
    }

    /**
     * Stream the full report (every matching patient, no paging) as a landscape A4 PDF.
     *
     * @param  array<string, mixed>  $filters
     * @param  array{categories: Collection<int, FeeCategory>, tests: Collection<int, FeeType>, users: Collection<int, User>}  $options
     */
    private function pdf(PatientsReportRequest $request, Carbon $startAt, Carbon $endAt, array $filters, array $options): StreamedResponse
    {
        set_time_limit(0);
        // mPDF keeps every page in memory until the file is written; a busy month needs a few hundred MB.
        ini_set('memory_limit', self::PDF_MEMORY_LIMIT);

        $tempDir = storage_path('app/mpdf');
        File::ensureDirectoryExists($tempDir);

        $period = $this->describePeriod($startAt, $endAt);
        $appliedFilters = $this->describeFilters($filters, $options);
        $summary = $request->wantsSummary() ? $this->summary($startAt, $endAt, $filters) : null;
        $total = $summary['patients'] ?? DB::query()->fromSub($this->patientsQuery($startAt, $endAt, $filters), 'patients')->count();

        // Room for the title block, plus a line for the filters, plus the column headings on list pages.
        $titleHeight = 24 + ($appliedFilters === [] ? 0 : 5);
        $listMarginTop = $titleHeight + 11;

        $fontData = (new FontVariables)->getDefaults()['fontdata'];
        $fontData['dejavusanscondensed']['useOTL'] = 0;
        $fontData['dejavusanscondensed']['useKashida'] = 0;

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'margin_left' => 8,
            'margin_right' => 8,
            'margin_top' => $summary === null ? $listMarginTop : $titleHeight + 4,
            'margin_bottom' => 12,
            'margin_header' => 6,
            'margin_footer' => 5,
            'default_font' => 'dejavusanscondensed',
            'fontdata' => $fontData,
            'tempDir' => $tempDir,
        ]);
        $mpdf->packTableData = true;
        $mpdf->simpleTables = true;
        $mpdf->useSubstitutions = false;
        $mpdf->SetTitle("Patients Report {$period}");
        $mpdf->WriteHTML(view('reports.patients-report.pdf-styles')->render(), HTMLParserMode::HEADER_CSS);
        $mpdf->SetHTMLFooter('<div style="font-size:7.5pt;text-align:center;">Page {PAGENO} of {nbpg}</div>');

        $logo = storage_path('app/public/Aimsa8.png');
        $header = [
            'logo' => File::exists($logo) ? $logo : null,
            'period' => $period,
            'total' => $total,
            'appliedFilters' => $appliedFilters,
        ];

        if ($summary !== null) {
            $mpdf->SetHTMLHeader(view('reports.patients-report.pdf-header', [...$header, 'withColumns' => false])->render());
            $mpdf->WriteHTML(view('reports.patients-report.pdf-summary', ['summary' => $summary])->render(), HTMLParserMode::HTML_BODY);
        }

        // On list pages the column headings sit in the page header, so each chunk below can be its own
        // small table: mPDF then frees every chunk instead of holding the whole list in memory.
        $mpdf->SetHTMLHeader(view('reports.patients-report.pdf-header', [...$header, 'withColumns' => true])->render());

        if ($summary !== null) {
            $mpdf->AddPageByArray(['margin-top' => $listMarginTop]);
        }

        $buffer = '';
        $number = 0;
        foreach ($this->patientsQuery($startAt, $endAt, $filters)->cursor() as $patient) {
            $number++;
            $buffer .= view('reports.patients-report.pdf-row', ['row' => $this->present($patient, $number)])->render();

            if ($number % self::PDF_ROWS_PER_CHUNK === 0) {
                $mpdf->WriteHTML('<table class="t">'.$buffer.'</table>', HTMLParserMode::HTML_BODY);
                $buffer = '';
            }
        }

        if ($number === 0) {
            $buffer = '<tr><td style="text-align:center;padding:12px;">No patients match these filters.</td></tr>';
        }

        if ($buffer !== '') {
            $mpdf->WriteHTML('<table class="t">'.$buffer.'</table>', HTMLParserMode::HTML_BODY);
        }

        $filename = 'patients-report-'.$startAt->format('Ymd').'-'.$endAt->format('Ymd').'.pdf';

        $response = response()->streamDownload(function () use ($mpdf, $filename): void {
            echo $mpdf->Output($filename, Destination::STRING_RETURN);
        }, $filename, ['Content-Type' => 'application/pdf']);

        if ($request->filled('download_token')) {
            $response->headers->setCookie(cookie('report_download', $request->input('download_token'), 1, '/', null, null, false));
        }

        return $response;
    }

    /**
     * @return array{categories: Collection<int, FeeCategory>, tests: Collection<int, FeeType>, users: Collection<int, User>}
     */
    private function filterOptions(): array
    {
        return [
            'categories' => FeeCategory::query()->orderBy('name')->get(['id', 'name']),
            'tests' => FeeType::query()->where('status', 'Normal')->orderBy('type')->get(['id', 'type', 'fee_category_id']),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * Human-readable list of the filters in use, shown above the report.
     *
     * @param  array<string, mixed>  $filters
     * @param  array{categories: Collection<int, FeeCategory>, tests: Collection<int, FeeType>, users: Collection<int, User>}  $options
     * @return list<string>
     */
    private function describeFilters(array $filters, array $options): array
    {
        $userName = fn (int $id): string => (string) $options['users']->firstWhere('id', $id)?->name;
        $described = [];

        if (isset($filters['category_ids'])) {
            $described[] = 'Category: '.$options['categories']->whereIn('id', $filters['category_ids'])->pluck('name')->implode(', ');
        }
        if (isset($filters['test_ids'])) {
            $described[] = 'Test / Chit: '.$options['tests']->whereIn('id', $filters['test_ids'])->pluck('type')->implode(', ');
        }
        if (isset($filters['sex'])) {
            $described[] = 'Sex: '.($filters['sex'] === '1' ? 'Male' : 'Female');
        }
        if (isset($filters['age_from']) || isset($filters['age_to'])) {
            $described[] = 'Age: '.($filters['age_from'] ?? 0).' to '.($filters['age_to'] ?? 'any').' years';
        }
        if (isset($filters['search'])) {
            $described[] = 'Search: '.$filters['search'];
        }
        if (isset($filters['address'])) {
            $described[] = 'Address: '.$filters['address'];
        }
        if (isset($filters['issued_by'])) {
            $described[] = 'Issued by: '.$userName($filters['issued_by']);
        }
        if (isset($filters['registered_by'])) {
            $described[] = 'Registered by: '.$userName($filters['registered_by']);
        }

        return $described;
    }

    /**
     * Patients under a year (ages kept in months or days) count as 0 years for the age filter;
     * an age with no unit is taken as years.
     */
    private function ageInYearsSql(): string
    {
        return "(CASE WHEN p.years_months IN ('Month(s)', 'Day(s)') THEN 0 ELSE p.age END)";
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function dateRange(PatientsReportRequest $request): array
    {
        return [
            Carbon::parse($request->input('start_date'))->startOfDay(),
            Carbon::parse($request->input('end_date'))->endOfDay(),
        ];
    }

    private function describePeriod(Carbon $startAt, Carbon $endAt): string
    {
        return $startAt->format('d-M-Y').' to '.$endAt->format('d-M-Y');
    }

    /**
     * Blank out filler values staff type into required fields, such as "--", "." or "0000".
     */
    private function clean(mixed $value): string
    {
        $value = trim((string) $value);

        return preg_match('/^[\s.,\/\-0]*$/', $value) === 1 ? '' : $value;
    }

    private function date(mixed $value): string
    {
        return $value ? Carbon::parse($value)->format('d-M-Y') : '';
    }
}
