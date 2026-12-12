<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function runPatientsReportPermissionMigration(): object
{
    $migration = require database_path('migrations/2026_12_12_133517_rename_lab_patients_report_permission.php');
    $migration->up();

    return $migration;
}

it('renames the lab permission so existing roles keep access, and can be rolled back', function () {
    $role = Role::findOrCreate('Administrator', 'sanctum');
    $role->givePermissionTo(Permission::findOrCreate('view lab patients reports', 'sanctum'));

    $migration = runPatientsReportPermissionMigration();

    expect(Permission::where('name', 'view lab patients reports')->exists())->toBeFalse()
        ->and($role->fresh()->hasPermissionTo('view patients reports', 'sanctum'))->toBeTrue();

    $migration->down();

    expect(Permission::where('name', 'view patients reports')->exists())->toBeFalse()
        ->and($role->fresh()->hasPermissionTo('view lab patients reports', 'sanctum'))->toBeTrue();
});

it('moves roles and users to the new permission and deletes the old one when both exist', function () {
    $role = Role::findOrCreate('Administrator', 'sanctum');
    $user = User::factory()->create();
    $role->givePermissionTo(Permission::findOrCreate('view lab patients reports', 'sanctum'));
    $user->givePermissionTo('view lab patients reports');
    Permission::findOrCreate('view patients reports', 'sanctum');

    runPatientsReportPermissionMigration();

    expect(Permission::where('name', 'view lab patients reports')->exists())->toBeFalse()
        ->and($role->fresh()->hasPermissionTo('view patients reports', 'sanctum'))->toBeTrue()
        ->and($user->fresh()->hasDirectPermission('view patients reports'))->toBeTrue();
});
