<?php

namespace App\Services\Curriculum\Access;

use App\Services\Curriculum\Approval\ApprovalStatus;

/**
 * The module's roles and every permission name, in one place (roles split on Nov 25, 2026: MD/31).
 * Check permissions with can()/canAny() (PHP), @can (Blade) or can: (routes). After changing this file, run
 * `php artisan db:seed --class=CurriculumRoleSeeder`. tests/Unit/PermissionChecksTest.php fails if code uses a
 * permission name that is not listed here.
 */
final class Roles
{
    public const SUPER_ADMIN = 'Super Admin';
    public const OAD_ADMIN = 'OAD Admin';
    public const OLOI_APPROVER = 'OLOI Approver';
    public const OLOI_VIEWER = 'OLOI Viewer';
    public const CHAIR = 'Department Chair';

    /** Roles that see every department (no program assignments), in the order the top bar names them. */
    public const ALL_DEPARTMENTS = [self::SUPER_ADMIN, self::OAD_ADMIN, self::OLOI_APPROVER, self::OLOI_VIEWER];

    public const PERMISSIONS = [
        // Everything the OAD Admin and the OLOI Approver can do, plus users, versions, review management and deletion.
        // Not the Chair's work.
        self::SUPER_ADMIN => [
            'curricula.view-all', 'curricula.manage-access', 'curricula.manage-version', 'curricula.remove',
            'curricula.manage-review', 'curricula.manage-oad-details', 'curricula.approve', 'curricula.return',
            'curricula.download',
        ],
        // Not curricula.manage-review since Dec 10, 2026: deleting remarks and resetting to Draft is the Super Admin's.
        self::OAD_ADMIN => ['curricula.view-all', 'curricula.manage-oad-details', 'curricula.download'],
        self::OLOI_APPROVER => ['curricula.view-all', 'curricula.approve', 'curricula.return', 'curricula.download'],
        self::OLOI_VIEWER => ['curricula.view-all'],
        self::CHAIR => [
            'curricula.view-assigned', 'curricula.create', 'curricula.edit-draft', 'curricula.submit', 'curricula.download',
        ],
    ];

    /** One sentence per role, shown on the Manage access page (role guide and the help line under the role field). */
    public const DESCRIPTIONS = [
        self::SUPER_ADMIN => 'Manages users and their roles, sets version numbers, manages review remarks and deletes '
            .'curricula. Can also do everything the OAD Admin and the OLOI Approver can.',
        self::OAD_ADMIN => 'Views the curricula OLOI has approved (Waiting for CHED and Approved), enters the BOR '
            .'Resolution No. and form code, and downloads the PDFs.',
        self::OLOI_APPROVER => 'Views every curriculum except drafts, approves or returns submissions with remarks, '
            .'records CHED\'s decision and downloads the PDFs.',
        self::OLOI_VIEWER => 'Views every curriculum except drafts, and its review history. Cannot download, approve '
            .'or return.',
        self::CHAIR => 'Creates and submits curricula for the programs and majors linked to their assigned department.',
    ];

    /**
     * The statuses an office role sees among every department's curricula (Dec 10, 2026). AccessScope::canView applies
     * it. A role not listed here (the Super Admin) sees every status; Department Chairs are not limited by status.
     */
    public const VISIBLE_STATUSES = [
        // Only curricula OLOI has approved: it enters the BOR Resolution No. from Waiting for CHED on.
        self::OAD_ADMIN => [ApprovalStatus::APPROVED, ApprovalStatus::AWAITING_CHED],
        // Everything but Draft (For Revision stays: OLOI returned it).
        self::OLOI_APPROVER => [ApprovalStatus::APPROVED, ApprovalStatus::AWAITING_CHED, ApprovalStatus::SUBMITTED, ApprovalStatus::RETURNED],
        self::OLOI_VIEWER => [ApprovalStatus::APPROVED, ApprovalStatus::AWAITING_CHED, ApprovalStatus::SUBMITTED, ApprovalStatus::RETURNED],
    ];

    /** Permissions that exist (and are checked) but no role gets by default; they are given to individual users. */
    public const EXTRA_PERMISSIONS = ['curricula.view-approved', 'curricula.revise-approved'];

    /** Every permission name, each once: the role permissions plus the extras. */
    public static function allPermissions(): array
    {
        return array_values(array_unique([...array_merge(...array_values(self::PERMISSIONS)), ...self::EXTRA_PERMISSIONS]));
    }
}
