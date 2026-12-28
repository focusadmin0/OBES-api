<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * E2-S2-T3: Seed the system roles.
 *
 * Safe to run many times: firstOrCreate never makes duplicates.
 * Run alone with:  php artisan db:seed --class=RoleSeeder
 */
class RoleSeeder extends Seeder
{
    /**
     * Role names used in code (middleware, policies, tests).
     * Show friendly labels like "Program Chair" in the Angular UI.
     */
    public const ADMIN = 'admin';

    public const REGISTRAR = 'registrar';

    public const DEAN = 'dean';

    public const PROGRAM_CHAIR = 'program_chair';

    public const FACULTY = 'faculty';

    public const STUDENT = 'student';

    public const CQI_COMMITTEE = 'cqicommittee';

    public const GUEST = 'guest';

    public const ROLES = [
        self::ADMIN,
        self::REGISTRAR,
        self::DEAN,
        self::PROGRAM_CHAIR,
        self::FACULTY,
        self::STUDENT,
        self::GUEST,
        self::CQI_COMMITTEE,
    ];

    public function run(): void
    {
        // Clear Spatie's cached roles/permissions so new roles are seen right away.
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::ROLES as $name) {
            Role::firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]);
        }
    }
}
