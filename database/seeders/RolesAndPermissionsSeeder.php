<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Module keys and the roles that can access them.
     *
     * @var array<string, array<string>>
     */
    private const ROLE_MODULES = [
        'administrador' => [
            // consulta is intentionally absent: access requires module.consulta.access
            // AND an active linked doctor (attend-patients middleware). The owner
            // (admin + medico roles) gets it via the medico role. See ADR-015.
            'inicio', 'tablero', 'pacientes', 'registro', 'citas', 'emergencia',
            'internamiento', 'cirugia', 'lab', 'img', 'impresos',
            'caja', 'cxc', 'cuadre', 'gastos', 'almacen', 'entrada',
            'admin', 'doctores', 'analisis', 'imgcat', 'habs', 'tema',
        ],
        'medico' => [
            'inicio', 'tablero', 'pacientes', 'citas', 'consulta', 'emergencia',
            'internamiento', 'cirugia', 'lab', 'img', 'impresos',
        ],
        'enfermeria' => [
            'tablero', 'emergencia', 'internamiento', 'cirugia', 'impresos',
        ],
        // The secretary also bills and runs the single cash register
        'secretaria' => [
            'inicio', 'tablero', 'pacientes', 'registro', 'citas', 'impresos',
            'caja', 'cxc', 'cuadre', 'gastos',
        ],
        'bioanalista' => [
            'lab', 'impresos',
        ],
        'imagenes' => [
            'img',
        ],
        'caja' => [
            'inicio', 'tablero', 'caja', 'cxc', 'cuadre', 'gastos', 'impresos',
        ],
        'almacen' => [
            'almacen', 'entrada',
        ],
    ];

    /**
     * Permissions for one action, not a module, and the roles that have them.
     * Any other user can be given one in «Usuarios y roles».
     *
     * @var array<string, array<string>>
     */
    public const ACTION_PERMISSIONS = [
        // Close by hand an account stuck open on an earlier day (bill or void it)
        'caja.cerrar-cuentas' => ['administrador'],
        // Gastos of any payment method and date, and their categories (the
        // rest of Gastos only records cash from their own shift, today)
        'gastos.administrar' => ['administrador'],
        // Sell medicines at the counter from Inicio, charged in their own shift
        'farmacia.vender' => ['administrador', 'secretaria', 'caja'],
    ];

    /**
     * Run the database seeds (idempotent).
     */
    public function run(): void
    {
        // Collect all unique module keys
        $allModules = collect(self::ROLE_MODULES)
            ->flatten()
            ->unique()
            ->values();

        // Create permissions
        foreach ($allModules as $module) {
            Permission::firstOrCreate(['name' => "module.{$module}.access", 'guard_name' => 'web']);
        }

        foreach (array_keys(self::ACTION_PERMISSIONS) as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Create roles and assign permissions
        foreach (self::ROLE_MODULES as $roleName => $modules) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            $permissions = collect($modules)->map(fn ($m) => "module.{$m}.access")
                ->merge(collect(self::ACTION_PERMISSIONS)->filter(fn (array $roles) => in_array($roleName, $roles, true))->keys());
            $role->syncPermissions($permissions->toArray());
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command->info('Roles and permissions seeded successfully.');
    }
}
