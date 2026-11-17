<?php

namespace App\Services\Curriculum\Access;

/**
 * The module's roles and every permission name, in one place.
 * Check permissions with can()/canAny() (PHP), @can (Blade) or can: (routes). After changing this file, run
 * `php artisan db:seed --class=CurriculumRoleSeeder`. tests/Unit/PermissionChecksTest.php fails if code uses a
 * permission name that is not listed here.
 */
final class Roles
{
    public const ADMIN = 'ADMIN';
    public const CHAIR = 'Department Chair';
    public const OLOI = 'OLOI';

    public const PERMISSIONS = [
        self::ADMIN => [
            'curricula.view-all', 'curricula.manage-version', 'curricula.remove',
            'curricula.manage-review', 'curricula.manage-access', 'curricula.manage-oad-details',
        ],
        self::CHAIR => ['curricula.view-assigned', 'curricula.create', 'curricula.edit-draft', 'curricula.submit'],
        self::OLOI => ['curricula.view-all', 'curricula.approve', 'curricula.return'],
    ];

    /** Permissions that exist (and are checked) but no role gets by default; they are given to individual users. */
    public const EXTRA_PERMISSIONS = ['curricula.view-approved', 'curricula.revise-approved'];

    /** Every permission name, each once: the role permissions plus the extras. */
    public static function allPermissions(): array
    {
        return array_values(array_unique([...array_merge(...array_values(self::PERMISSIONS)), ...self::EXTRA_PERMISSIONS]));
    }
}
