<?php

namespace Tests\Unit;

use App\Services\Curriculum\Approval\ApprovalStatus;
use PHPUnit\Framework\TestCase;

class ApprovalStatusTest extends TestCase
{
    public function test_the_four_statuses_and_their_labels(): void
    {
        $this->assertSame(['draft', 'submitted', 'returned', 'approved'], [
            ApprovalStatus::DRAFT, ApprovalStatus::SUBMITTED, ApprovalStatus::RETURNED, ApprovalStatus::APPROVED,
        ]);
        // Same keys, order and wording as the former ListService::STATUSES (the filter order).
        $this->assertSame(
            ['approved' => 'Approved', 'submitted' => 'For Approval', 'draft' => 'Draft', 'returned' => 'For Revision'],
            ApprovalStatus::LABELS,
        );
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
