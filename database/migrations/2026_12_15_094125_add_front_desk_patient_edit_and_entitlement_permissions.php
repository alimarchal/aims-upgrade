<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const GUARDS = ['web', 'sanctum'];

    private const FRONT_DESK_ROLE = 'Front Desk/Receptionist';

    private const ENTITLEMENT_PERMISSION = 'edit patient entitlement';

    /**
     * Front Desk/Receptionist gets "edit patients" so they can update patient details.
     * "edit patient entitlement" is created but given to no role: only users who are
     * later granted it (and Super-Admin through Gate::before) can change entitlement.
     * No other role is touched.
     */
    public function up(): void
    {
        $now = now();

        foreach (self::GUARDS as $guard) {
            foreach (['edit patients', self::ENTITLEMENT_PERMISSION] as $name) {
                DB::table('permissions')->updateOrInsert(
                    ['name' => $name, 'guard_name' => $guard],
                    ['updated_at' => $now, 'created_at' => $now]
                );
            }

            $editPatientsId = DB::table('permissions')
                ->where('name', 'edit patients')
                ->where('guard_name', $guard)
                ->value('id');

            $frontDeskRoleId = DB::table('roles')
                ->where('name', self::FRONT_DESK_ROLE)
                ->where('guard_name', $guard)
                ->value('id');

            if ($frontDeskRoleId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $editPatientsId,
                    'role_id' => $frontDeskRoleId,
                ]);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $editPatientsIds = DB::table('permissions')->where('name', 'edit patients')->pluck('id');
        $frontDeskRoleIds = DB::table('roles')->where('name', self::FRONT_DESK_ROLE)->pluck('id');

        DB::table('role_has_permissions')
            ->whereIn('permission_id', $editPatientsIds)
            ->whereIn('role_id', $frontDeskRoleIds)
            ->delete();

        $entitlementIds = DB::table('permissions')->where('name', self::ENTITLEMENT_PERMISSION)->pluck('id');

        DB::table('role_has_permissions')->whereIn('permission_id', $entitlementIds)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $entitlementIds)->delete();
        DB::table('permissions')->whereIn('id', $entitlementIds)->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
