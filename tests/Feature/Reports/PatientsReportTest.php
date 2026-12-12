<?php

use App\Models\Chit;
use App\Models\Department;
use App\Models\FeeCategory;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\PatientTest;
use App\Models\User;
use Spatie\Permission\Models\Permission;

function patientsReportViewer(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo([
        Permission::findOrCreate('view reports', 'sanctum'),
        Permission::findOrCreate('view patients reports', 'sanctum'),
    ]);

    return $user;
}

/**
 * Bill one invoice for a patient with the given fee types.
 *
 * @param  list<FeeType>  $feeTypes
 */
function billTests(Patient $patient, array $feeTypes, string $at = '2026-12-05 10:00:00', ?User $issuer = null, string $status = 'Normal'): Invoice
{
    $invoice = Invoice::forceCreate([
        'user_id' => ($issuer ?? User::factory()->create())->id, 'patient_id' => $patient->id, 'total_amount' => 0,
        'hif_amount' => 0, 'government_non_government' => $patient->government_non_gov, 'created_at' => $at,
    ]);

    foreach ($feeTypes as $feeType) {
        PatientTest::forceCreate([
            'patient_id' => $patient->id, 'invoice_id' => $invoice->id, 'fee_type_id' => $feeType->id,
            'government_non_gov' => $patient->government_non_gov, 'total_amount' => 100, 'hif_amount' => 0,
            'status' => $status, 'created_at' => $at,
        ]);
    }

    return $invoice;
}

function issueChit(Patient $patient, FeeType $feeType, string $at = '2026-12-05 10:00:00', ?User $issuer = null, ?Department $department = null): Chit
{
    return Chit::factory()->create([
        'patient_id' => $patient->id, 'fee_type_id' => $feeType->id, 'issued_date' => $at,
        'user_id' => ($issuer ?? User::factory()->create())->id,
        'department_id' => ($department ?? Department::factory()->create())->id,
    ]);
}

/**
 * @return array{haematology: FeeType, radiology: FeeType, chit: FeeType}
 */
function reportFeeTypes(): array
{
    return [
        'haematology' => FeeType::factory()->create(['type' => 'Blood CP', 'status' => 'Normal', 'fee_category_id' => FeeCategory::factory()->create(['id' => 8, 'name' => 'Haematology'])->id]),
        'radiology' => FeeType::factory()->create(['type' => 'X-Ray Chest', 'status' => 'Normal', 'fee_category_id' => FeeCategory::factory()->create(['id' => 2, 'name' => 'Radiology'])->id]),
        'chit' => FeeType::factory()->create(['type' => 'Chit Fee', 'status' => 'Normal', 'fee_category_id' => FeeCategory::factory()->create(['id' => 13, 'name' => 'OPD'])->id]),
    ];
}

$range = ['start_date' => '2026-12-03', 'end_date' => '2026-12-10'];

it('only lets users with the permission see the card and open the report', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('view reports', 'sanctum'));

    $this->actingAs($user)->get(route('reports.misc.patients-report'))->assertForbidden();
    $this->actingAs($user)->get(route('reports.index'))->assertDontSee(route('reports.misc.patients-report'));

    $this->actingAs(patientsReportViewer())->get(route('reports.index'))->assertSee(route('reports.misc.patients-report'));
});

it('is empty until a date range is chosen', function () {
    reportFeeTypes();

    $this->actingAs(patientsReportViewer())
        ->get(route('reports.misc.patients-report'))
        ->assertSuccessful()
        ->assertViewHas('searched', false)
        ->assertSee('Click Search Filters, choose a date range and press Search.');
});

it('lists each patient once with every test and chit in the range', function () use ($range) {
    ['haematology' => $haematology, 'radiology' => $radiology, 'chit' => $chitFee] = reportFeeTypes();
    $issuer = User::factory()->create(['name' => 'Ali Awan']);
    $clerk = User::factory()->create(['name' => 'Khawaja']);
    $registrar = User::factory()->create(['name' => 'Asifa Bukhari']);
    $medicine = Department::factory()->create(['name' => 'Medicine']);
    $patient = Patient::factory()->create(['first_name' => 'BADRA', 'last_name' => 'NISA', 'user_id' => $registrar->id]);

    $invoice = billTests($patient, [$haematology, $radiology], '2026-12-03 09:15:00', $issuer);
    $chit = issueChit($patient, $chitFee, '2026-12-10 18:00:00', $clerk, $medicine);
    billTests($patient, [$haematology], '2026-12-11 08:00:00', $issuer);
    issueChit($patient, $chitFee, '2026-12-02 08:00:00', $clerk, $medicine);
    billTests(Patient::factory()->create(), [$haematology], status: 'Return');

    $this->actingAs(patientsReportViewer())
        ->get(route('reports.misc.patients-report', $range))
        ->assertSuccessful()
        ->assertViewHas('rows', fn (array $rows): bool => count($rows) === 1
            && $rows[0]['name'] === trim($patient->title.' BADRA NISA')
            && $rows[0]['tests'] === 'Blood CP, X-Ray Chest'
            && $rows[0]['chits'] === 'Chit Fee (Medicine)'
            && $rows[0]['invoice_ids'] === (string) $invoice->id
            && $rows[0]['chit_ids'] === (string) $chit->id
            && $rows[0]['visit_times'] === '03-Dec-26 09:15 AM, 10-Dec-26 06:00 PM'
            && $rows[0]['registered_by'] === 'Asifa Bukhari'
            && $rows[0]['issued_by'] === 'Ali Awan, Khawaja')
        ->assertViewHas('summary', null)
        ->assertDontSee('category-summary')
        ->assertDontSee('Entitled');
});

it('shows the category summary only when asked for', function () use ($range) {
    ['haematology' => $haematology, 'chit' => $chitFee] = reportFeeTypes();
    $patient = Patient::factory()->create();
    billTests($patient, [$haematology]);
    issueChit($patient, $chitFee);
    issueChit(Patient::factory()->create(), $chitFee);

    $this->actingAs(patientsReportViewer())
        ->get(route('reports.misc.patients-report', $range + ['show_summary' => 1]))
        ->assertSuccessful()
        ->assertSee('category-summary')
        ->assertViewHas('summary', fn (array $summary): bool => $summary['patients'] === 2
            && $summary['tests'] === 1
            && $summary['invoices'] === 1
            && $summary['chits'] === 2
            && $summary['categories'] === [
                ['name' => 'Haematology', 'patients' => 1, 'items' => 1],
                ['name' => 'OPD', 'patients' => 2, 'items' => 2],
            ]);
});

it('narrows the patients with each filter', function (Closure $filters, string $expected) use ($range) {
    ['haematology' => $haematology, 'chit' => $chitFee] = reportFeeTypes();
    $issuer = User::factory()->create();
    $registrar = User::factory()->create();

    $aslam = Patient::factory()->create(['first_name' => 'ASLAM', 'sex' => true, 'age' => 70, 'years_months' => 'Year(s)', 'address' => 'Gojra', 'mobile' => '0300-1111111', 'phone' => null, 'cnic' => null]);
    $aslam->forceFill(['id' => 7654321])->save();
    $zainab = Patient::factory()->create(['first_name' => 'ZAINAB', 'sex' => false, 'age' => 6, 'years_months' => 'Month(s)', 'address' => 'Chatter', 'user_id' => $registrar->id, 'mobile' => '0300-2222222', 'phone' => null, 'cnic' => null]);
    billTests($aslam, [$haematology], issuer: $issuer);
    issueChit($zainab, $chitFee);

    $query = $range + $filters(compact('haematology', 'chitFee', 'issuer', 'registrar'));

    $this->actingAs(patientsReportViewer())
        ->get(route('reports.misc.patients-report', $query))
        ->assertSuccessful()
        ->assertViewHas('rows', fn (array $rows): bool => count($rows) === 1 && str_contains($rows[0]['name'], $expected));
})->with([
    'category' => [fn (array $data): array => ['category_ids' => [13]], 'ZAINAB'],
    'test' => [fn (array $data): array => ['test_ids' => [$data['haematology']->id]], 'ASLAM'],
    'chit fee type' => [fn (array $data): array => ['test_ids' => [$data['chitFee']->id]], 'ZAINAB'],
    'sex' => [fn (array $data): array => ['sex' => '0'], 'ZAINAB'],
    'age (months count as 0 years)' => [fn (array $data): array => ['age_from' => 0, 'age_to' => 1], 'ZAINAB'],
    'search by mobile' => [fn (array $data): array => ['search' => '1111111'], 'ASLAM'],
    'search by MR no' => [fn (array $data): array => ['search' => '7654321'], 'ASLAM'],
    'address' => [fn (array $data): array => ['address' => 'chat'], 'ZAINAB'],
    'issued by' => [fn (array $data): array => ['issued_by' => $data['issuer']->id], 'ASLAM'],
    'registered by' => [fn (array $data): array => ['registered_by' => $data['registrar']->id], 'ZAINAB'],
]);

it('downloads every matching patient as a pdf, with or without the summary', function (array $options) use ($range) {
    ['haematology' => $haematology, 'chit' => $chitFee] = reportFeeTypes();
    billTests(Patient::factory()->create(), [$haematology]);
    issueChit(Patient::factory()->create(), $chitFee);

    $response = $this->actingAs(patientsReportViewer())
        ->get(route('reports.misc.patients-report', $range + ['output' => 'pdf'] + $options));

    $response->assertSuccessful()->assertDownload('patients-report-20261203-20261210.pdf');
    expect($response->streamedContent())->toStartWith('%PDF');
})->with([
    'without summary' => [[]],
    'with summary' => [['show_summary' => 1]],
]);

it('rejects an unknown category and a reversed date range', function () use ($range) {
    reportFeeTypes();
    $viewer = patientsReportViewer();

    $this->actingAs($viewer)->get(route('reports.misc.patients-report', $range + ['category_ids' => [999]]))->assertSessionHasErrors('category_ids.0');
    $this->actingAs($viewer)->get(route('reports.misc.patients-report', ['start_date' => '2026-12-10', 'end_date' => '2026-12-03']))->assertSessionHasErrors('end_date');
});
