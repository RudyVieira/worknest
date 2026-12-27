<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const array PERMISSIONS = ['create_equipment_types', 'edit_equipment_types', 'delete_equipment_types'];

    /**
     * Equipment types are shared by every space: an owner renaming one changed
     * the spaces of the others. New databases get this from the roles seeder.
     */
    public function up(): void
    {
        DB::table('role_has_permissions')
            ->whereIn('role_id', $this->ownerRole())
            ->whereIn('permission_id', DB::table('permissions')->whereIn('name', self::PERMISSIONS)->select('id'))
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach ($this->ownerRole()->pluck('id') as $role) {
            foreach (DB::table('permissions')->whereIn('name', self::PERMISSIONS)->pluck('id') as $permission) {
                DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function ownerRole(): Builder
    {
        return DB::table('roles')->where('name', 'owner')->select('id');
    }
};
