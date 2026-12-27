<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Create the permissions and the admin, owner and user roles.
     */
    public function run(): void
    {
        $permissions = [
            // Space permissions
            'view_spaces',
            'create_spaces',
            'edit_spaces',
            'delete_spaces',

            // User permissions
            'view_users',
            'create_users',
            'edit_users',
            'delete_users',
            'manage_user_roles',
            'assign_space_owner',

            // Equipment permissions
            'view_equipment_types',
            'create_equipment_types',
            'edit_equipment_types',
            'delete_equipment_types',

            // Space equipment permissions
            'manage_space_equipment',

            // Schedule permissions
            'view_schedules',
            'create_schedules',
            'edit_schedules',
            'delete_schedules',

            // Reservation permissions
            'view_all_reservations',
            'view_own_space_reservations',

            // Invoice permissions
            'view_all_invoices',
            'view_own_space_invoices',

            // Statistics permissions
            'view_all_statistics',
            'view_own_space_statistics',

            // Legacy permissions
            'manage users',
            'manage spaces',
            'manage reservations',
            'view reports',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Create Admin role
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions([
            'view_spaces',
            'create_spaces',
            'edit_spaces',
            'delete_spaces',
            'view_users',
            'create_users',
            'edit_users',
            'delete_users',
            'manage_user_roles',
            'assign_space_owner',
            'view_equipment_types',
            'create_equipment_types',
            'edit_equipment_types',
            'delete_equipment_types',
            'manage_space_equipment',
            'view_schedules',
            'create_schedules',
            'edit_schedules',
            'delete_schedules',
            'view_all_reservations',
            'view_all_invoices',
            'view_all_statistics',
            'manage users',
            'manage spaces',
            'manage reservations',
            'view reports',
        ]);

        // Create Space Owner role
        $ownerRole = Role::firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);
        $ownerRole->syncPermissions([
            'view_equipment_types',
            'create_equipment_types',
            'edit_equipment_types',
            'delete_equipment_types',
            'manage_space_equipment',
            'view_schedules',
            'create_schedules',
            'edit_schedules',
            'delete_schedules',
            'view_own_space_reservations',
            'view_own_space_invoices',
            'view_own_space_statistics',
            'manage spaces',
            'view reports',
        ]);

        // Create User role
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

        // Reset cached roles and permissions
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
