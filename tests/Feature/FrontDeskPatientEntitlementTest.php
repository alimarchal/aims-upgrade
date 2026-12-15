<?php

use App\Models\Chit;
use App\Models\Department;
use App\Models\FeeType;
use App\Models\GovernmentDepartment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['view patients', 'edit patients', 'edit patient entitlement', 'create chits', 'create invoices'] as $name) {
        Permission::findOrCreate($name, 'sanctum');
    }

    Role::findOrCreate('Front Desk/Receptionist', 'sanctum')
        ->syncPermissions(['view patients', 'edit patients', 'create chits', 'create invoices']);
    Role::findOrCreate('Super-Admin', 'sanctum');

    DB::table('government_departments')->insertOrIgnore([
        'id' => 95, 'name' => 'SEHAT SAHULAT PROGRAM', 'created_at' => now(), 'updated_at' => now(),
    ]);
});

function frontDeskUser(): User
{
    $user = User::factory()->create();
    $user->assignRole('Front Desk/Receptionist');

    return $user;
}

/**
 * @return array<string, mixed>
 */
function patientUpdatePayload(Patient $patient, array $overrides = []): array
{
    return array_merge([
        'title' => $patient->title,
        'first_name' => $patient->first_name,
        'mobile' => $patient->mobile,
        'address' => $patient->address,
        'cnic' => $patient->cnic,
        'government_non_gov' => $patient->government_non_gov,
        'government_department_id' => $patient->government_department_id,
        'designation' => $patient->designation,
        'government_card_no' => $patient->government_card_no,
    ], $overrides);
}

it('gives front desk edit patients and creates the entitlement permission for no role, and rolls back', function () {
    $frontDesk = Role::findOrCreate('Front Desk/Receptionist', 'sanctum')->syncPermissions(['view patients']);
    $administrator = Role::findOrCreate('Administrator', 'sanctum')->syncPermissions(['view patients']);
    Permission::where('name', 'edit patient entitlement')->delete();

    $migration = require database_path('migrations/2026_12_15_094125_add_front_desk_patient_edit_and_entitlement_permissions.php');
    $migration->up();

    expect($frontDesk->fresh()->hasPermissionTo('edit patients', 'sanctum'))->toBeTrue()
        ->and($administrator->fresh()->hasPermissionTo('edit patients', 'sanctum'))->toBeFalse()
        ->and(Permission::where('name', 'edit patient entitlement')->pluck('guard_name')->sort()->values()->all())->toBe(['sanctum', 'web'])
        ->and(DB::table('role_has_permissions')
            ->whereIn('permission_id', Permission::where('name', 'edit patient entitlement')->pluck('id'))
            ->exists())->toBeFalse();

    $migration->down();

    expect($frontDesk->fresh()->hasPermissionTo('edit patients', 'sanctum'))->toBeFalse()
        ->and(Permission::where('name', 'edit patient entitlement')->exists())->toBeFalse();
});

it('lets front desk update patient details but keeps the entitlement unchanged', function () {
    $user = frontDeskUser();
    $department = GovernmentDepartment::factory()->create();
    $patient = Patient::factory()->create([
        'government_non_gov' => 0,
        'government_department_id' => null,
        'designation' => null,
        'government_card_no' => null,
        'cnic' => null,
    ]);

    $response = $this->actingAs($user)->put(route('patient.update', $patient), patientUpdatePayload($patient, [
        'first_name' => 'Updated Name',
        'cnic' => '12345-1234567-1',
        'government_non_gov' => 1,
        'government_department_id' => $department->id,
        'designation' => 'Officer',
        'government_card_no' => 'CARD-1',
        'sehat_sahulat_patient_id' => 'SSP-P-1',
    ]));

    $response->assertRedirect(route('patient.index'));
    $patient->refresh();
    expect($patient->first_name)->toBe('Updated Name')
        ->and($patient->cnic)->toBe('12345-1234567-1')
        ->and((int) $patient->government_non_gov)->toBe(0)
        ->and($patient->government_department_id)->toBeNull()
        ->and($patient->designation)->toBeNull()
        ->and($patient->government_card_no)->toBeNull()
        ->and($patient->sehat_sahulat_patient_id)->toBeNull();
});

it('lets a user with the entitlement permission change the entitlement', function () {
    $user = frontDeskUser();
    $user->givePermissionTo('edit patient entitlement');
    $department = GovernmentDepartment::factory()->create();
    $patient = Patient::factory()->create(['government_non_gov' => 0, 'government_department_id' => null]);

    $this->actingAs($user)->put(route('patient.update', $patient), patientUpdatePayload($patient, [
        'government_non_gov' => 1,
        'government_department_id' => $department->id,
        'designation' => 'Officer',
        'government_card_no' => 'CARD-1',
    ]))->assertRedirect(route('patient.index'));

    $patient->refresh();
    expect((int) $patient->government_non_gov)->toBe(1)
        ->and($patient->government_department_id)->toBe($department->id)
        ->and($patient->designation)->toBe('Officer')
        ->and($patient->government_card_no)->toBe('CARD-1');
});

it('shows the entitlement read-only on the edit page without the permission', function () {
    $patient = Patient::factory()->create(['government_non_gov' => 0]);

    $this->actingAs(frontDeskUser())->get(route('patient.edit', $patient))
        ->assertOk()
        ->assertSee('Patient entitlement is locked.')
        ->assertDontSee('name="government_non_gov"', false)
        ->assertDontSee('name="government_department_id"', false);
});

it('shows the editable entitlement fields on the edit page with the permission', function () {
    $user = frontDeskUser();
    $user->givePermissionTo('edit patient entitlement');
    $patient = Patient::factory()->create(['government_non_gov' => 0]);

    $this->actingAs($user)->get(route('patient.edit', $patient))
        ->assertOk()
        ->assertDontSee('Patient entitlement is locked.')
        ->assertSee('name="government_department_id"', false);
});

function chitDepartment(): Department
{
    FeeType::factory()->create(['type' => 'Specialist ENT', 'status' => 'Normal']);

    return Department::create(['name' => 'Specialist ENT', 'daily_patient_limit' => 100, 'category' => 'OPD']);
}

/**
 * @return array<string, mixed>
 */
function sehatSahulatChitPayload(Department $department): array
{
    return [
        'ipd_opd' => 1,
        'department_id' => $department->id,
        'government_non_gov' => 1,
        'government_department_id' => 95,
        'sehat_sahulat_visit_no' => 'SSP-V-NEW',
        'sehat_sahulat_patient_id' => 'SSP-P-NEW',
    ];
}

it('does not make a private patient entitled through a Sehat Sahulat chit without the permission', function () {
    $department = chitDepartment();
    $patient = Patient::factory()->create(['government_non_gov' => 0, 'government_department_id' => null]);

    $this->actingAs(frontDeskUser())
        ->post(route('patient.issue-new-chitStore', $patient), sehatSahulatChitPayload($department))
        ->assertSessionMissing('error')
        ->assertRedirect();

    $patient->refresh();
    expect(Chit::where('patient_id', $patient->id)->count())->toBe(1)
        ->and((int) $patient->government_non_gov)->toBe(0)
        ->and($patient->government_department_id)->toBeNull()
        ->and($patient->sehat_sahulat_visit_no)->toBeNull();
});

it('refreshes the Sehat Sahulat IDs of an existing Sehat Sahulat patient without the permission', function () {
    $department = chitDepartment();
    $patient = Patient::factory()->create([
        'government_non_gov' => 1,
        'government_department_id' => 95,
        'sehat_sahulat_visit_no' => 'SSP-V-OLD',
        'sehat_sahulat_patient_id' => 'SSP-P-OLD',
    ]);

    $this->actingAs(frontDeskUser())
        ->post(route('patient.issue-new-chitStore', $patient), sehatSahulatChitPayload($department))
        ->assertSessionMissing('error')
        ->assertRedirect();

    $patient->refresh();
    expect($patient->sehat_sahulat_visit_no)->toBe('SSP-V-NEW')
        ->and($patient->sehat_sahulat_patient_id)->toBe('SSP-P-NEW');
});

it('makes a patient Sehat Sahulat through a chit with the permission', function () {
    $user = frontDeskUser();
    $user->givePermissionTo('edit patient entitlement');
    $department = chitDepartment();
    $patient = Patient::factory()->create(['government_non_gov' => 0, 'government_department_id' => null]);

    $this->actingAs($user)
        ->post(route('patient.issue-new-chitStore', $patient), sehatSahulatChitPayload($department))
        ->assertSessionMissing('error')
        ->assertRedirect();

    $patient->refresh();
    expect((int) $patient->government_non_gov)->toBe(1)
        ->and($patient->government_department_id)->toBe(95)
        ->and($patient->sehat_sahulat_visit_no)->toBe('SSP-V-NEW');
});

it('blocks right-click on the make invoice page for front desk', function () {
    $patient = Patient::factory()->create();

    $this->actingAs(frontDeskUser())->get(route('patient.proceed', $patient))
        ->assertOk()
        ->assertSee('id="inspect-guard-modal"', false);
});

it('does not block right-click on the make invoice page for super admin', function () {
    $user = User::factory()->create();
    $user->assignRole('Super-Admin');
    $patient = Patient::factory()->create();

    $this->actingAs($user)->get(route('patient.proceed', $patient))
        ->assertOk()
        ->assertDontSee('id="inspect-guard-modal"', false);
});
