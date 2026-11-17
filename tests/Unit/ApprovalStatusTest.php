<?php

namespace Tests\Unit;

use App\Services\Curriculum\Approval\ApprovalStatus;
use PHPUnit\Framework\TestCase;

class ApprovalStatusTest extends TestCase
{
    public function test_the_statuses_and_their_labels(): void
    {
        $this->assertSame(['draft', 'submitted', 'returned', 'awaiting_ched', 'approved'], [
            ApprovalStatus::DRAFT, ApprovalStatus::SUBMITTED, ApprovalStatus::RETURNED, ApprovalStatus::AWAITING_CHED,
            ApprovalStatus::APPROVED,
        ]);
        // The filter order: the former ListService::STATUSES, plus "Waiting for CHED" (Nov 18, 2026) after Approved.
        $this->assertSame(
            ['approved' => 'Approved', 'awaiting_ched' => 'Waiting for CHED', 'submitted' => 'For Approval',
                'draft' => 'Draft', 'returned' => 'For Revision'],
            ApprovalStatus::LABELS,
        );
    }

    public function test_return_reasons_and_their_wording(): void
    {
        $this->assertSame(['draft_corrections', 'ched_corrections'], array_keys(ApprovalStatus::RETURN_REASONS));
        $this->assertSame('Returned for draft corrections', ApprovalStatus::returnReasonText('draft_corrections'));
        $this->assertSame(
            'Returned for corrections in accordance with CHED',
            ApprovalStatus::returnReasonText('ched_corrections'),
        );
        // Returns saved before the reasons existed, or an unknown value, show no reason.
        $this->assertNull(ApprovalStatus::returnReasonText(null));
        $this->assertNull(ApprovalStatus::returnReasonText('unknown'));
    }

    public function test_official_version_means_approved_or_reset_after_approval(): void
    {
        $this->assertTrue(ApprovalStatus::isOfficialVersion(['approval_status' => 'approved']));
        $this->assertTrue(ApprovalStatus::isOfficialVersion(['approval_status' => 'draft', 'approval_reset_at' => '2026-11-17T08:00:00+00:00']));
        $this->assertFalse(ApprovalStatus::isOfficialVersion(['approval_status' => 'draft']));
        $this->assertFalse(ApprovalStatus::isOfficialVersion(['approval_status' => 'submitted', 'approval_reset_at' => '']));
        $this->assertFalse(ApprovalStatus::isOfficialVersion([]));
    }

    public function test_a_missing_status_means_draft(): void
    {
        $this->assertSame('draft', ApprovalStatus::of([]));
        $this->assertSame('draft', ApprovalStatus::of(['approval_status' => null]));
        $this->assertSame('returned', ApprovalStatus::of(['approval_status' => 'returned']));
    }
}
