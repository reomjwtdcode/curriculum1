<?php

namespace App\Services\Curriculum\Approval;

/**
 * The four approval statuses, used by curricula and by program requests alike.
 * They are stored as these plain strings (database columns, record arrays), so constants are used instead of an
 * enum. Type the constants, never the strings; tests/Unit/NoHandTypedStatusesTest.php checks this.
 *
 *   draft ──submit──► submitted ──approve──► approved
 *     ▲                   │
 *     └──── returned ◄────┘ return (with remarks)
 */
final class ApprovalStatus
{
    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const RETURNED = 'returned';

    public const APPROVED = 'approved';

    /** Display names, in the order the status filters show them. */
    public const LABELS = [
        self::APPROVED => 'Approved',
        self::SUBMITTED => 'For Approval',
        self::DRAFT => 'Draft',
        self::RETURNED => 'For Revision',
    ];

    /** A record array's status. A missing status means draft (records saved before statuses existed). */
    public static function of(array $record): string
    {
        return $record['approval_status'] ?? self::DRAFT;
    }

    /**
     * Whether a record counts as an official version: approved, or approved and later reset to draft by Admin
     * (approval_reset_at is set; it keeps its version number). Used for version numbering, for "is this the latest
     * version?", and for hiding legacy drafts that a later version replaced.
     */
    public static function isOfficialVersion(array $record): bool
    {
        return self::of($record) === self::APPROVED || ! empty($record['approval_reset_at']);
    }
}
