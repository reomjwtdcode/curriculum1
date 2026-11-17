<?php

namespace App\Services\Curriculum\Approval;

/**
 * The approval statuses. Stored as these plain strings (database columns, record arrays), so constants are used
 * instead of an enum. Type the constants, never the strings; tests/Unit/NoHandTypedStatusesTest.php checks this.
 *
 * Curricula (MD/28_Approval_Stages.md). CHED is not a user: OLOI records CHED's decision.
 *   - A Chair submits a draft, or a returned proposal after saving corrections:  → submitted
 *   - OLOI, from submitted:      approve-oloi → awaiting_ched;  approve → approved;
 *                                return-draft or return-ched → returned (remarks required, reason kept)
 *   - OLOI, from awaiting_ched:  approve → approved;  return-ched → returned
 *   (ApprovalService::DECISIONS holds these moves.)
 *
 * Program requests use only draft, submitted, returned and approved, with a plain approve/return.
 */
final class ApprovalStatus
{
    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const RETURNED = 'returned';

    /** Approved by OLOI and sent to CHED; locked until OLOI records CHED's decision. Curricula only. */
    public const AWAITING_CHED = 'awaiting_ched';

    /** Final approval (for curricula: approved by OLOI and CHED). Creates the official version. */
    public const APPROVED = 'approved';

    /** Display names, in the order the status filters show them. */
    public const LABELS = [
        self::APPROVED => 'Approved',
        self::AWAITING_CHED => 'Waiting for CHED',
        self::SUBMITTED => 'For Approval',
        self::DRAFT => 'Draft',
        self::RETURNED => 'For Revision',
    ];

    /** Why OLOI returned a curriculum. Saved as return_reason on the record and on its history entry. */
    public const RETURN_DRAFT_CORRECTIONS = 'draft_corrections';

    public const RETURN_CHED_CORRECTIONS = 'ched_corrections';

    public const RETURN_REASONS = [
        self::RETURN_DRAFT_CORRECTIONS => 'Draft corrections',
        self::RETURN_CHED_CORRECTIONS => 'Corrections in accordance with CHED',
    ];

    /** "Returned for draft corrections"; null when no known reason was recorded (returns before Nov 2026). */
    public static function returnReasonText(?string $reason): ?string
    {
        return isset(self::RETURN_REASONS[$reason ?? '']) ? 'Returned for '.lcfirst(self::RETURN_REASONS[$reason]) : null;
    }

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
