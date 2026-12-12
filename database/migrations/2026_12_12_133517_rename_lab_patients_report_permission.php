<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The report now covers every department's tests and chits, not only the lab, so
     * "view lab patients reports" becomes "view patients reports" and the old name is removed.
     * Every role and user that held the old permission keeps access through the new one.
     */
    public function up(): void
    {
        $this->replace('view lab patients reports', 'view patients reports');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->replace('view patients reports', 'view lab patients reports');
    }

    private function replace(string $from, string $to): void
    {
        DB::transaction(function () use ($from, $to): void {
            foreach (['web', 'sanctum'] as $guard) {
                $fromId = DB::table('permissions')->where('name', $from)->where('guard_name', $guard)->value('id');

                if ($fromId === null) {
                    continue;
                }

                $toId = DB::table('permissions')->where('name', $to)->where('guard_name', $guard)->value('id');

                if ($toId === null) {
                    DB::table('permissions')->where('id', $fromId)->update(['name' => $to, 'updated_at' => now()]);

                    continue;
                }

                // Both names exist: hand the old permission's roles and users to the new one, then delete the old one.
                DB::table('role_has_permissions')->where('permission_id', $fromId)->get()
                    ->each(fn (object $row) => DB::table('role_has_permissions')->insertOrIgnore([
                        'permission_id' => $toId,
                        'role_id' => $row->role_id,
                    ]));

                DB::table('model_has_permissions')->where('permission_id', $fromId)->get()
                    ->each(fn (object $row) => DB::table('model_has_permissions')->insertOrIgnore([
                        'permission_id' => $toId,
                        'model_type' => $row->model_type,
                        'model_id' => $row->model_id,
                    ]));

                DB::table('role_has_permissions')->where('permission_id', $fromId)->delete();
                DB::table('model_has_permissions')->where('permission_id', $fromId)->delete();
                DB::table('permissions')->where('id', $fromId)->delete();
            }
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
