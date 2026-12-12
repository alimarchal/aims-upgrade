<?php

use App\Models\FeeCategory;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\PatientTest;
use App\Models\User;
use Spatie\Permission\Models\Permission;

function labPatientsViewer(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo([
        Permission::findOrCreate('view reports', 'sanctum'),
        Permission::findOrCreate('view lab patients reports', 'sanctum'),
    ]);

    return $user;
}

/**
 * Bill one invoice for a patient with the given lab fee types.
 *
 * @param  list<FeeType>  $feeTypes
 */
function billLabTests(Patient $patient, array $feeTypes, string $at = '2026-12-05 10:00:00', ?User $issuer = null, string $status = 'Normal'): Invoice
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

/**
 * @return array{haematology: FeeType, serology: FeeType, opd: FeeType}
 */
function labFeeTypes(): array
{
    return [
        'haematology' => FeeType::factory()->create(['type' => 'Blood CP', 'status' => 'Normal', 'fee_category_id' => FeeCategory::factory()->create(['id' => 8, 'name' => 'Haematology'])->id]),
        'serology' => FeeType::factory()->create(['type' => 'HBSAG', 'status' => 'Normal', 'fee_category_id' => FeeCategory::factory()->create(['id' => 11, 'name' => 'Serology'])->id]),
        'opd' => FeeType::factory()->create(['type' => 'OPD Chit', 'status' => 'Normal', 'fee_category_id' => FeeCategory::factory()->create(['id' => 13, 'name' => 'OPD'])->id]),
    ];
}

$range = ['start_date' => '2026-12-03', 'end_date' => '2026-12-10'];

it('only lets users with the permission see the card and open the report', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('view reports', 'sanctum'));

    $this->actingAs($user)->get(route('reports.misc.lab-patients'))->assertForbidden();
    $this->actingAs($user)->get(route('reports.index'))->assertDontSee(route('reports.misc.lab-patients'));

    $this->actingAs(labPatientsViewer())->get(route('reports.index'))->assertSee(route('reports.misc.lab-patients'));
});

it('is empty until a date range is chosen', function () {
    labFeeTypes();

    $this->actingAs(labPatientsViewer())
        ->get(route('reports.misc.lab-patients'))
        ->assertSuccessful()
        ->assertViewHas('searched', false)
        ->assertSee('Select a date range and press Search.');
});

it('lists each lab patient once with every lab test and visit in the range', function () use ($range) {
    ['haematology' => $haematology, 'serology' => $serology, 'opd' => $opd] = labFeeTypes();
    $issuer = User::factory()->create(['name' => 'Ali Awan']);
    $registrar = User::factory()->create(['name' => 'Asifa Bukhari']);
    $patient = Patient::factory()->create(['first_name' => 'BADRA', 'last_name' => 'NISA', 'user_id' => $registrar->id, 'government_non_gov' => true]);

    $first = billLabTests($patient, [$haematology, $opd], '2026-12-03 09:15:00', $issuer);
    $second = billLabTests($patient, [$serology], '2026-12-10 18:00:00', $issuer);
    billLabTests($patient, [$serology], '2026-12-11 08:00:00', $issuer);
    billLabTests(Patient::factory()->create(), [$haematology], '2026-12-05 10:00:00', status: 'Return');
    billLabTests(Patient::factory()->create(), [$opd]);

    $this->actingAs(labPatientsViewer())
        ->get(route('reports.misc.lab-patients', $range))
        ->assertSuccessful()
        ->assertViewHas('rows', fn (array $rows): bool => count($rows) === 1
            && $rows[0]['name'] === trim($patient->title.' BADRA NISA')
            && $rows[0]['tests'] === 'Blood CP, HBSAG'
            && $rows[0]['invoice_ids'] === $first->id.', '.$second->id
            && $rows[0]['visit_times'] === '03-Dec-26 09:15 AM, 10-Dec-26 06:00 PM'
            && $rows[0]['registered_by'] === 'Asifa Bukhari'
            && $rows[0]['issued_by'] === 'Ali Awan')
        ->assertViewHas('summary', fn (array $summary): bool => $summary['patients'] === 1
            && $summary['invoices'] === 2
            && $summary['tests'] === 2
            && $summary['categories'] === [
                ['name' => 'Haematology', 'patients' => 1, 'tests' => 1],
                ['name' => 'Serology', 'patients' => 1, 'tests' => 1],
            ])
        ->assertDontSee('Entitled');
});

it('narrows the patients with each filter', function (Closure $filters, string $expected) use ($range) {
    ['haematology' => $haematology, 'serology' => $serology] = labFeeTypes();
    $issuer = User::factory()->create();
    $registrar = User::factory()->create();

    $aslam = Patient::factory()->create(['first_name' => 'ASLAM', 'sex' => true, 'age' => 70, 'years_months' => 'Year(s)', 'address' => 'Gojra', 'mobile' => '0300-1111111', 'phone' => null, 'cnic' => null]);
    $aslam->forceFill(['id' => 7654321])->save();
    $zainab = Patient::factory()->create(['first_name' => 'ZAINAB', 'sex' => false, 'age' => 6, 'years_months' => 'Month(s)', 'address' => 'Chatter', 'user_id' => $registrar->id, 'mobile' => '0300-2222222', 'phone' => null, 'cnic' => null]);
    billLabTests($aslam, [$haematology], issuer: $issuer);
    billLabTests($zainab, [$serology]);

    $query = $range + $filters(compact('haematology', 'serology', 'issuer', 'registrar', 'aslam'));

    $this->actingAs(labPatientsViewer())
        ->get(route('reports.misc.lab-patients', $query))
        ->assertSuccessful()
        ->assertViewHas('rows', fn (array $rows): bool => count($rows) === 1 && str_contains($rows[0]['name'], $expected));
})->with([
    'category' => [fn (array $data): array => ['category_ids' => [11]], 'ZAINAB'],
    'test' => [fn (array $data): array => ['test_ids' => [$data['haematology']->id]], 'ASLAM'],
    'sex' => [fn (array $data): array => ['sex' => '0'], 'ZAINAB'],
    'age (months count as 0 years)' => [fn (array $data): array => ['age_from' => 0, 'age_to' => 1], 'ZAINAB'],
    'search by mobile' => [fn (array $data): array => ['search' => '1111111'], 'ASLAM'],
    'search by MR no' => [fn (array $data): array => ['search' => '7654321'], 'ASLAM'],
    'address' => [fn (array $data): array => ['address' => 'chat'], 'ZAINAB'],
    'issued by' => [fn (array $data): array => ['issued_by' => $data['issuer']->id], 'ASLAM'],
    'registered by' => [fn (array $data): array => ['registered_by' => $data['registrar']->id], 'ZAINAB'],
]);

it('downloads every matching patient as a pdf', function () use ($range) {
    ['haematology' => $haematology] = labFeeTypes();
    billLabTests(Patient::factory()->create(), [$haematology]);

    $response = $this->actingAs(labPatientsViewer())
        ->get(route('reports.misc.lab-patients', $range + ['output' => 'pdf']));

    $response->assertSuccessful()->assertDownload('lab-patients-20261203-20261210.pdf');
    expect($response->streamedContent())->toStartWith('%PDF');
});

it('rejects non-lab categories and a reversed date range', function () use ($range) {
    labFeeTypes();
    $viewer = labPatientsViewer();

    $this->actingAs($viewer)->get(route('reports.misc.lab-patients', $range + ['category_ids' => [13]]))->assertSessionHasErrors('category_ids.0');
    $this->actingAs($viewer)->get(route('reports.misc.lab-patients', ['start_date' => '2026-12-10', 'end_date' => '2026-12-03']))->assertSessionHasErrors('end_date');
});
